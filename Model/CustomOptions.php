<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Option\Value;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as Tax;

class CustomOptions
{
    private const TEXT = ['field', 'area'];
    private const SINGLE = ['drop_down', 'radio'];
    private const MULTIPLE = ['checkbox', 'multiple'];

    /**
     * @param StoreManagerInterface $stores
     * @param Tax $tax
     */
    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly Tax $tax
    ) {
    }

    /**
     * Describe supported options. An unsupported option makes the entire product use its product page.
     *
     * @param Product $product
     * @return array|null
     */
    public function describe(Product $product): ?array
    {
        if (!in_array($product->getTypeId(), ['simple', 'virtual'], true)) {
            return null;
        }
        $options = $product->getOptions();
        if (!$options) {
            return $product->getHasOptions() ? null : [];
        }

        $fields = [];
        $supported = [...self::TEXT, ...self::SINGLE, ...self::MULTIPLE, 'date'];
        foreach ($options as $option) {
            $type = (string)$option->getType();
            $id = (string)$option->getId();
            if (!preg_match('/^[1-9][0-9]*$/D', $id)
                || !in_array($type, $supported, true)
            ) {
                return null;
            }

            $field = [
                'id' => $id,
                'label' => $this->label((string)$option->getTitle()),
                'required' => (bool)$option->getIsRequire(),
                'type' => $type,
                'max' => in_array($type, self::TEXT, true) ? max(0, (int)$option->getMaxCharacters()) : 0,
                'amount' => 0.0,
                'values' => []
            ];
            if (in_array($type, self::SINGLE, true) || in_array($type, self::MULTIPLE, true)) {
                foreach ($option->getValues() ?? [] as $value) {
                    $valueId = (string)$value->getId();
                    $amount = $this->amount($product, $value->getPrice(), $value->getPriceType());
                    if (!preg_match('/^[1-9][0-9]*$/D', $valueId) || $amount === null) {
                        return null;
                    }
                    $field['values'][] = [
                        'id' => $valueId,
                        'label' => $this->label((string)$value->getTitle()),
                        'amount' => $amount
                    ];
                }
                if (!$field['values']) {
                    return null;
                }
            } else {
                $amount = $this->amount($product, $option->getPrice(), $option->getPriceType());
                if ($amount === null) {
                    return null;
                }
                $field['amount'] = $amount;
            }
            $fields[] = $field;
        }
        return $fields;
    }

    /**
     * Validate the posted Magento options and return their additional unit price.
     *
     * @param array $fields
     * @param mixed $options
     * @return float
     */
    public function validate(array $fields, mixed $options): float
    {
        [, $amount] = $this->normalize($fields, $options);
        return $amount;
    }

    /**
     * Match the submitted options to the buy request saved on the actual quote item.
     *
     * @param array $fields
     * @param array $options
     * @param array $saved
     * @return bool
     */
    public function matches(array $fields, array $options, array $saved): bool
    {
        try {
            [$requested] = $this->normalize($fields, $options);
            [$persisted] = $this->normalize($fields, $saved);
            return $requested === $persisted;
        } catch (LocalizedException) {
            return false;
        }
    }

    /**
     * Validate option ownership and normalize values for the saved line comparison.
     *
     * @param array $fields
     * @param mixed $options
     * @return array
     */
    private function normalize(array $fields, mixed $options): array
    {
        if (!is_array($options)) {
            throw $this->invalid();
        }
        $known = array_column($fields, null, 'id');
        foreach (array_keys($options) as $id) {
            if (!isset($known[$id])) {
                throw $this->invalid();
            }
        }

        $normalized = [];
        $amount = 0.0;
        foreach ($fields as $field) {
            $id = $field['id'];
            $value = $options[$id] ?? null;
            $type = $field['type'];
            if ($value === null || $value === '' || $value === []) {
                if ($field['required']) {
                    throw $this->invalid();
                }
                continue;
            }

            if (in_array($type, self::TEXT, true)) {
                if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                    throw $this->invalid();
                }
                $value = trim(str_replace(["\r\n", "\n\r", "\r"], "\n", $value));
                if ($value === '') {
                    if ($field['required']) {
                        throw $this->invalid();
                    }
                    continue;
                }
                if (($type === 'field' && str_contains($value, "\n"))
                    || ($field['max'] > 0 && mb_strlen($value, 'UTF-8') > $field['max'])
                ) {
                    throw $this->invalid();
                }
                $amount += $field['amount'];
            } elseif (in_array($type, self::SINGLE, true) || in_array($type, self::MULTIPLE, true)) {
                $multiple = in_array($type, self::MULTIPLE, true);
                if ($multiple ? (!is_array($value) || !array_is_list($value)) : !is_string($value)) {
                    throw $this->invalid();
                }
                $values = $multiple ? $value : [$value];
                $allowed = array_column($field['values'], 'amount', 'id');
                $seen = [];
                foreach ($values as $choice) {
                    if (!is_string($choice) || !isset($allowed[$choice]) || isset($seen[$choice])) {
                        throw $this->invalid();
                    }
                    $seen[$choice] = true;
                    $amount += $allowed[$choice];
                }
                if ($multiple) {
                    sort($value, SORT_STRING);
                }
            } elseif ($type === 'date') {
                if (!is_array($value) || count($value) !== 2
                    || !is_string($value['date'] ?? null) || !is_string($value['date_internal'] ?? null)
                    || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value['date'], $parts)
                    || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])
                    || $value['date_internal'] !== $value['date'] . ' 00:00:00'
                ) {
                    throw $this->invalid();
                }
                $value = $value['date'];
                $amount += $field['amount'];
            } else {
                throw $this->invalid();
            }
            $normalized[$id] = $value;
        }
        ksort($normalized);
        return [$normalized, $amount];
    }

    /**
     * Only quote prices we can display without currency or tax conversion.
     *
     * @param Product $product
     * @param mixed $price
     * @param mixed $type
     * @return float|null
     */
    private function amount(Product $product, mixed $price, mixed $type): ?float
    {
        if ($price === null || $price === '') {
            return 0.0;
        }
        if (!is_numeric($price) || !is_finite((float)$price) || (float)$price < 0) {
            return null;
        }
        $price = (float)$price;
        if ($price === 0.0) {
            return 0.0;
        }
        $store = $this->stores->getStore();
        if ($store->getBaseCurrencyCode() !== $store->getCurrentCurrencyCode()
            || $this->tax->priceIncludesTax() || !$this->tax->displayPriceExcludingTax()
        ) {
            return null;
        }
        if ($type === Value::TYPE_PERCENT) {
            $base = $product->getPriceInfo()->getPrice(FinalPrice::PRICE_CODE)->getValue();
            return is_numeric($base) && (float)$base >= 0 ? (float)$base * $price / 100 : null;
        }
        return $type === 'fixed' ? $price : null;
    }

    /**
     * Decode product option labels for plain text display.
     *
     * @param string $value
     * @return string
     */
    private function label(string $value): string
    {
        // The dialog writes these labels as text nodes.
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Create the storefront validation error.
     *
     * @return LocalizedException
     */
    private function invalid(): LocalizedException
    {
        return new LocalizedException(__('Choose a valid value for each product option.'));
    }
}
