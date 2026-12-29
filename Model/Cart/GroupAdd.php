<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Model\UnitPrice;
use KramKit\AjaxCart\Observer\AddedLine;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Cart;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Model\Quote;

class GroupAdd
{
    /**
     * @param Settings $settings
     * @param Suggestions $suggestions
     * @param ProductRepositoryInterface $products
     * @param UnitPrice $prices
     * @param Cart $cart
     * @param AddedLine $tracker
     * @param OrderSpec $spec
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly Suggestions $suggestions,
        private readonly ProductRepositoryInterface $products,
        private readonly UnitPrice $prices,
        private readonly Cart $cart,
        private readonly AddedLine $tracker,
        private readonly OrderSpec $spec
    ) {
    }

    /**
     * Add one of each selected recommendation inside the active quote transaction.
     *
     * @param Quote $quote
     * @param array $input
     * @return array
     */
    public function apply(Quote $quote, array $input): array
    {
        $offers = $this->offers($input);
        $current = array_column($this->suggestions->choices($quote), 'offer', 'id');
        if (array_diff_key($offers, $current)) {
            throw new LocalizedException(__('Some selected recommendations are no longer available.'));
        }
        if (array_diff_assoc($offers, $current)) {
            return ['state' => 'price'];
        }

        $products = $this->loadProducts(array_keys($offers), (int)$quote->getStoreId());
        foreach ($products as $id => $product) {
            if ($this->prices->formatted($product) !== $offers[$id]) {
                return ['state' => 'price'];
            }
        }

        $receipt = $this->add($quote, $products);
        if ($this->settings->redirectToCart()) {
            $receipt['redirect'] = $quote->getStore()->getUrl('checkout/cart');
        }
        return $receipt;
    }

    /**
     * The offer keys are canonical positive product IDs and the values are displayed prices.
     *
     * @param array $input
     * @return array<int, string>
     */
    private function offers(array $input): array
    {
        $offers = $input['offers'] ?? null;
        if (!$this->settings->quickAdd() || !is_array($offers) || count($offers) < 2 || count($offers) > 3
            || array_diff(array_keys($input), ['intent', 'form_key', 'version', 'offers'])
        ) {
            throw new LocalizedException(__('Select two or three available recommendations.'));
        }
        foreach ($offers as $id => $price) {
            if (!is_int($id) || $id < 1 || !is_string($price) || $price === '' || !mb_check_encoding($price, 'UTF-8')) {
                throw new LocalizedException(__('Select two or three available recommendations.'));
            }
        }
        return $offers;
    }

    /**
     * Load the store-scoped products used by the native add and verify that they still need no options.
     *
     * @param int[] $ids
     * @param int $store
     * @return Product[]
     */
    private function loadProducts(array $ids, int $store): array
    {
        $products = [];
        foreach ($ids as $id) {
            try {
                $product = $this->products->getById($id, false, $store);
            } catch (NoSuchEntityException $error) {
                throw new LocalizedException(__('Some selected recommendations are no longer available.'), $error);
            }
            if (!$product instanceof Product || !in_array($product->getTypeId(), ['simple', 'virtual'], true)
                || $product->getHasOptions() || $product->getRequiredOptions() || $product->getOptions()
                || !$product->isVisibleInCatalog() || !$product->isVisibleInSiteVisibility()
                || !$this->prices->mayDisplay($product)
            ) {
                throw new LocalizedException(__('Some selected recommendations are no longer available.'));
            }
            $products[$id] = $product;
        }
        return $products;
    }

    /**
     * Track Magento's actual lines, including merges, and save only after every add succeeds.
     *
     * @param Quote $quote
     * @param Product[] $products
     * @return array
     */
    private function add(Quote $quote, array $products): array
    {
        if ($quote->getHasError()) {
            throw new LocalizedException(__('The selected recommendations could not be added together.'));
        }
        $before = [];
        foreach ($quote->getAllVisibleItems() as $line) {
            $before[spl_object_id($line)] = (float)$line->getQty();
        }
        $this->tracker->watch();
        try {
            foreach ($products as $product) {
                $this->cart->addProduct($product, ['qty' => 1]);
            }
        } finally {
            $lines = $this->tracker->take();
        }

        $byProduct = [];
        foreach ($lines as $line) {
            $byProduct[(int)$line->getProductId()] = $line;
        }
        if (count($lines) !== count($products) || array_diff_key($products, $byProduct) || $quote->getHasError()) {
            throw new LocalizedException(__('The selected recommendations could not be added together.'));
        }
        foreach ($lines as $line) {
            if ($line->getHasError() || $line->isDeleted()
                || (float)$line->getQty() !== ($before[spl_object_id($line)] ?? 0.0) + 1.0
            ) {
                throw new LocalizedException(__('Check the available quantities for the selected recommendations.'));
            }
        }

        $quote->setTotalsCollectedFlag(false);
        $this->cart->save();
        $confirmed = [];
        foreach (array_keys($products) as $id) {
            $line = $byProduct[$id];
            $quantity = (float)$line->getQty();
            if (!$line->getId() || $line->getHasError() || $line->isDeleted() || $quote->getHasError()
                || $quantity !== ($before[spl_object_id($line)] ?? 0.0) + 1.0
            ) {
                throw new LocalizedException(__('The selected recommendations could not be added together.'));
            }
            $confirmed[] = [
                'line' => (int)$line->getId(),
                'product' => $id,
                'qty' => $quantity,
                'variant' => $this->spec->fingerprint($line)
            ];
        }
        return ['state' => 'added', 'confirmed' => $confirmed] + $confirmed[0];
    }
}
