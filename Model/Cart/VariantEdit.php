<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\PreviewData;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Cart;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;

class VariantEdit
{
    /**
     * @param Cart $cart
     * @param PreviewData $previews
     * @param Selection $selections
     * @param OrderSpec $spec
     * @param SerializerInterface $serializer
     */
    public function __construct(
        private readonly Cart $cart,
        private readonly PreviewData $previews,
        private readonly Selection $selections,
        private readonly OrderSpec $spec,
        private readonly SerializerInterface $serializer
    ) {
    }

    /**
     * Read the selected attributes from the quote without loading the variant matrix.
     *
     * @param Item $item
     * @return array<int, string>
     */
    public function selection(Item $item): array
    {
        $product = $item->getData('product');
        if (!$product instanceof Product || $product->getTypeId() !== Configurable::TYPE_CODE
            || $product->getOptions() || $item->getParentItem() || $item->getParentItemId()
            || $item->isDeleted() || $item->getCustomPrice() !== null || $item->getOriginalCustomPrice() !== null
        ) {
            return [];
        }

        $child = $this->child($item);
        $childProduct = $child?->getData('product');
        $childId = (int)$child?->getProductId();
        if (!$childProduct instanceof Product || !in_array($childProduct->getTypeId(), ['simple', 'virtual'], true)
            || $childProduct->getOptions() || !$childId
            || (string)$item->getOptionByCode('simple_product')?->getValue() !== (string)$childId
            || array_diff(array_keys($item->getOptionsByCode()), [
                'info_buyRequest', 'attributes', 'simple_product', 'product_qty_' . $childId
            ])
            || array_diff(array_keys($child->getOptionsByCode()), ['info_buyRequest', 'parent_product_id'])
        ) {
            return [];
        }

        return $this->attributes($item);
    }

    /**
     * Replace the selected variant while the caller holds the quote transaction.
     *
     * @param Quote $quote
     * @param array $line
     * @param array $input
     * @return array
     * @throws LocalizedException
     */
    public function apply(Quote $quote, array $line, array $input): array
    {
        $allowed = ['intent', 'form_key', 'item', 'version', 'qty', 'super_attribute', 'price'];
        if (array_diff(array_keys($input), $allowed)) {
            throw new LocalizedException(__('Review the available options and try again.'));
        }

        $id = (int)$line['id'];
        $product = (int)$line['product'];
        $item = $quote->getItemById($id);
        if (!$item || (int)$item->getProductId() !== $product || empty($line['selection'])
            || $this->selection($item) !== $line['selection']
        ) {
            throw new LocalizedException(__('Change the options on the shopping cart page.'));
        }

        $preview = $this->previews->get($product, false);
        if (empty($preview['purchase']['choices']['variants'])) {
            throw new LocalizedException(__('Change the options on the shopping cart page.'));
        }
        $requested = $input['super_attribute'] ?? null;
        $qty = $input['qty'] ?? null;
        $price = $this->selections->price($preview, $requested, $qty);
        ksort($requested, SORT_NUMERIC);

        $others = [];
        foreach ($quote->getAllVisibleItems() as $other) {
            $otherId = (int)$other->getId();
            if ($otherId === $id || (int)$other->getProductId() !== $product) {
                continue;
            }
            if ($this->attributes($other) === $requested) {
                throw new LocalizedException(
                    __('This option combination is already in your cart. Edit that item instead.')
                );
            }
            $others[$otherId] = (float)$other->getQty();
        }

        if ($price !== ($input['price'] ?? null)) {
            return ['state' => 'price', 'price' => $price];
        }

        // Magento uses the request ID to reset the quantity if the original item is reused.
        $updated = $this->cart->updateItem($id, ['id' => $id, 'qty' => (int)$qty, 'super_attribute' => $requested]);
        if (!$updated instanceof Item) {
            throw new LocalizedException(__('Check the available options, quantity and pack size.'));
        }

        $this->verify($quote, $updated, $product, (int)$qty, $requested, $others);
        $this->cart->save();
        $this->verify($quote, $updated, $product, (int)$qty, $requested, $others);
        if (!$updated->getId()) {
            throw new LocalizedException(__('Could not verify the updated cart item.'));
        }

        return [
            'state' => 'updated',
            'line' => (int)$updated->getId(),
            'product' => $product,
            'variant' => $this->spec->fingerprint($updated),
            'qty' => (int)$qty,
            'previous' => $id
        ];
    }

    /**
     * Validate the replacement and detect any native merge or other change to lines for this product.
     *
     * @param Quote $quote
     * @param Item $updated
     * @param int $product
     * @param int $qty
     * @param array $requested
     * @param array $others
     * @return void
     */
    private function verify(Quote $quote, Item $updated, int $product, int $qty, array $requested, array $others): void
    {
        $lines = $quote->getAllVisibleItems();
        if (!in_array($updated, $lines, true) || (int)$updated->getProductId() !== $product
            || $updated->getHasError() || $this->child($updated)?->getHasError()
            || (float)$updated->getQty() !== (float)$qty || $this->selection($updated) !== $requested
            || !$this->spec->matches([], ['super_attribute' => $requested], $updated)
        ) {
            throw new LocalizedException(__('Check the available options, quantity and pack size.'));
        }

        $remaining = [];
        foreach ($lines as $line) {
            if ($line !== $updated && (int)$line->getProductId() === $product) {
                $remaining[(int)$line->getId()] = (float)$line->getQty();
            }
        }
        if (array_diff_assoc($others, $remaining) || array_diff_assoc($remaining, $others)) {
            throw new LocalizedException(__('Could not change the options without changing another cart item.'));
        }
    }

    /**
     * Look up the single active child in Magento's in-memory quote item tree.
     *
     * @param Item $item
     * @return Item|null
     */
    private function child(Item $item): ?Item
    {
        $children = array_values(array_filter(
            $item->getChildren() ?? [],
            static fn (Item $child): bool => !$child->isDeleted()
        ));
        return count($children) === 1 ? $children[0] : null;
    }

    /**
     * Keep only a complete numeric attribute map from Magento's native quote option.
     *
     * @param Item $item
     * @return array<int, string>
     */
    private function attributes(Item $item): array
    {
        $option = $item->getOptionByCode('attributes');
        if (!$option) {
            return [];
        }
        try {
            $attributes = $this->serializer->unserialize($option->getValue());
        } catch (\InvalidArgumentException) {
            return [];
        }
        if (!is_array($attributes)) {
            return [];
        }
        foreach ($attributes as $id => $value) {
            if (!is_int($id) || $id < 1 || (!is_int($value) && !is_string($value))
                || !preg_match('/^[1-9][0-9]*$/D', (string)$value)
            ) {
                return [];
            }
        }
        ksort($attributes, SORT_NUMERIC);
        return array_map('strval', $attributes);
    }
}
