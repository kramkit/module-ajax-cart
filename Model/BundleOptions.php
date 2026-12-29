<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Bundle\Model\Product\Price;
use Magento\Bundle\Pricing\Price\BundleSelectionFactory;
use Magento\Bundle\Pricing\Price\FinalPrice;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\TierPrice;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as Tax;

class BundleOptions
{
    private const TYPES = ['select', 'radio', 'checkbox', 'multi'];
    private const MAX_QUANTITY = 10000;

    /**
     * @param BundleSelectionFactory $prices
     * @param StoreManagerInterface $stores
     * @param Tax $tax
     * @param UnitPrice $visibility
     */
    public function __construct(
        private readonly BundleSelectionFactory $prices,
        private readonly StoreManagerInterface $stores,
        private readonly Tax $tax,
        private readonly UnitPrice $visibility
    ) {
    }

    /**
     * Describe a bundle only when its price can be calculated for every supported selection.
     *
     * @param Product $product
     * @return array|null
     */
    public function describe(Product $product): ?array
    {
        if ($product->getTypeId() !== 'bundle' || $product->getOptions() || !$this->safeStore()
            || $this->hasTierPrices($product)
        ) {
            return null;
        }
        $priceType = $product->getPriceType();
        if (!in_array((string)$priceType, ['0', '1'], true)) {
            return null;
        }
        $base = (int)$priceType === Price::PRICE_TYPE_FIXED
            ? $product->getPriceInfo()->getPrice(FinalPrice::PRICE_CODE)->getPriceWithoutOption()->getValue()
            : 0.0;
        if (!$this->validAmount($base)) {
            return null;
        }

        $type = $product->getTypeInstance();
        $type->setStoreFilter($product->getStoreId(), $product);
        $options = $type->getOptionsCollection($product);
        $selections = $type->getSelectionsCollection($type->getOptionsIds($product), $product);
        $selections->addAttributeToSelect(['msrp', 'msrp_display_actual_price_type']);
        $selections->addTierPriceData();
        $options = $options->appendSelections($selections, true, false);
        if (!$options || count($options) > 12) {
            return null;
        }

        $fields = [];
        $count = 0;
        foreach ($options as $option) {
            $id = (string)$option->getOptionId();
            $typeName = (string)$option->getType();
            if (!preg_match('/^[1-9][0-9]*$/D', $id) || !in_array($typeName, self::TYPES, true)) {
                return null;
            }
            $field = [
                'id' => $id,
                'label' => trim(strip_tags((string)$option->getTitle())),
                'type' => $typeName,
                'required' => (bool)$option->getRequired(),
                'values' => []
            ];
            foreach ($option->getSelections() ?? [] as $selection) {
                if (!$selection->isSalable()) {
                    continue;
                }
                $selectionId = (string)$selection->getSelectionId();
                $qty = $this->defaultQuantity($selection->getSelectionQty());
                if (!preg_match('/^[1-9][0-9]*$/D', $selectionId)
                    || $qty === null || $this->hasTierPrices($selection) || !$this->visibility->mayDisplay($selection)
                    || $selection->getOptions() || $selection->getHasOptions()
                    || !in_array($selection->getTypeId(), ['simple', 'virtual'], true)
                    || ++$count > 32
                ) {
                    return null;
                }
                $amount = $this->prices->create($product, $selection, 1)->getValue();
                if (!$this->validAmount($amount)) {
                    return null;
                }
                $field['values'][] = [
                    'id' => $selectionId,
                    'label' => trim(strip_tags((string)$selection->getName())),
                    'amount' => (float)$amount,
                    'qty' => $qty,
                    'editable' => (bool)$selection->getSelectionCanChangeQty()
                ];
            }
            if (!$field['values']) {
                if ($field['required']) {
                    return null;
                }
                continue;
            }
            $fields[] = $field;
        }

        return $fields ? ['base' => (float)$base, 'fields' => $fields] : null;
    }

    /**
     * Validate the native bundle fields and return the unit price.
     *
     * @param array $description
     * @param mixed $options
     * @param mixed $quantities
     * @return float
     * @throws LocalizedException
     */
    public function validate(array $description, mixed $options, mixed $quantities): float
    {
        [, $amount] = $this->normalize($description, $options, $quantities, false);
        return $amount;
    }

    /**
     * Compare the complete submitted and persisted native buy requests.
     *
     * @param array $description
     * @param array $post
     * @param array $saved
     * @return bool
     */
    public function matches(array $description, array $post, array $saved): bool
    {
        try {
            [$requested] = $this->normalize(
                $description,
                $post['bundle_option'] ?? [],
                $post['bundle_option_qty'] ?? [],
                false
            );
            [$persisted] = $this->normalize(
                $description,
                $saved['bundle_option'] ?? [],
                $saved['bundle_option_qty'] ?? [],
                true
            );
            return $requested === $persisted;
        } catch (LocalizedException) {
            return false;
        }
    }

    /**
     * Normalize selections and quantities to compare equivalent native buy requests.
     *
     * @param array $description
     * @param mixed $options
     * @param mixed $quantities
     * @param bool $saved
     * @return array
     */
    private function normalize(array $description, mixed $options, mixed $quantities, bool $saved): array
    {
        if (!is_array($options) || !is_array($quantities) || !$options) {
            throw $this->invalid();
        }
        $fields = array_column($description['fields'], null, 'id');
        foreach (array_keys($options + $quantities) as $id) {
            if (!isset($fields[$id])) {
                throw $this->invalid();
            }
        }
        $normalized = [];
        $amount = $description['base'];
        foreach ($fields as $id => $field) {
            $selection = $options[$id] ?? null;
            if ($selection === null || $selection === '' || $selection === []) {
                if ($field['required'] || array_key_exists($id, $quantities)) {
                    throw $this->invalid();
                }
                continue;
            }

            $multiple = in_array($field['type'], ['checkbox', 'multi'], true);
            if ($multiple && !is_array($selection)) {
                throw $this->invalid();
            }
            if (!$multiple && !is_string($selection) && !($saved && is_int($selection))) {
                throw $this->invalid();
            }
            if ($field['type'] === 'multi' && !array_is_list($selection)) {
                throw $this->invalid();
            }
            $values = $multiple ? $selection : [$selection];
            $allowed = array_column($field['values'], null, 'id');
            $selected = [];
            foreach ($values as $key => $value) {
                if ((!is_string($value) && !($saved && is_int($value))) || !isset($allowed[$value])
                    || isset($selected[$value]) || ($field['type'] === 'checkbox' && (string)$key !== (string)$value)
                ) {
                    throw $this->invalid();
                }
                $selected[$value] = $allowed[$value];
            }

            $inputQty = $quantities[$id] ?? null;
            if (array_key_exists($id, $quantities) && $inputQty === null) {
                throw $this->invalid();
            }
            if ($multiple && $inputQty !== null && !is_array($inputQty)) {
                throw $this->invalid();
            }
            if (!$multiple && is_array($inputQty)) {
                throw $this->invalid();
            }
            if ($multiple && is_array($inputQty)) {
                foreach ($inputQty as $selectionId => $providedQty) {
                    if (!isset($selected[$selectionId]) || $providedQty === null) {
                        throw $this->invalid();
                    }
                }
            }
            foreach ($selected as $selectionId => $value) {
                if ($multiple && is_array($inputQty) && $value['editable']
                    && !array_key_exists($selectionId, $inputQty)
                ) {
                    throw $this->invalid();
                }
                $provided = $multiple ? ($inputQty[$selectionId] ?? null) : $inputQty;
                $qty = $value['qty'];
                if ($provided !== null) {
                    if (!$value['editable']
                        || (!is_string($provided) && !($saved && (is_int($provided) || is_float($provided))))
                        || !$this->validQuantity((string)$provided)
                    ) {
                        throw $this->invalid();
                    }
                    $qty = (int)$provided;
                }
                $normalized[$id][$selectionId] = $qty;
                $amount += $value['amount'] * $qty;
            }
            ksort($normalized[$id]);
        }
        ksort($normalized);
        return [$normalized, (float)$amount];
    }

    /**
     * Restrict calculations to a single currency and tax-exclusive display and input.
     *
     * @return bool
     */
    private function safeStore(): bool
    {
        $store = $this->stores->getStore();
        return $store->getBaseCurrencyCode() === $store->getCurrentCurrencyCode()
            && !$this->tax->priceIncludesTax() && $this->tax->displayPriceExcludingTax();
    }

    /**
     * Quantity-dependent tier prices cannot be represented by a single unit amount.
     *
     * @param Product $product
     * @return bool
     */
    private function hasTierPrices(Product $product): bool
    {
        return (bool)$product->getPriceInfo()->getPrice(TierPrice::PRICE_CODE)->getTierPriceList();
    }

    /**
     * Check that a price is finite and nonnegative.
     *
     * @param mixed $amount
     * @return bool
     */
    private function validAmount(mixed $amount): bool
    {
        return is_numeric($amount) && is_finite((float)$amount) && (float)$amount >= 0;
    }

    /**
     * Convert Magento's decimal database quantity to a supported whole quantity.
     *
     * @param mixed $quantity
     * @return int|null
     */
    private function defaultQuantity(mixed $quantity): ?int
    {
        if ($quantity === null || $quantity === '' || (is_numeric($quantity) && (float)$quantity === 0.0)) {
            return 1;
        }
        if (!is_numeric($quantity)) {
            return null;
        }
        $quantity = (float)$quantity;
        return $quantity >= 1 && $quantity <= self::MAX_QUANTITY && floor($quantity) === $quantity
            ? (int)$quantity : null;
    }

    /**
     * Check the submitted whole quantity.
     *
     * @param string $qty
     * @return bool
     */
    private function validQuantity(string $qty): bool
    {
        return preg_match('/^[1-9][0-9]{0,4}$/D', $qty) === 1 && (int)$qty <= self::MAX_QUANTITY;
    }

    /**
     * Create a shopper-facing validation error.
     *
     * @return LocalizedException
     */
    private function invalid(): LocalizedException
    {
        return new LocalizedException(__('Choose valid bundle options and quantities.'));
    }
}
