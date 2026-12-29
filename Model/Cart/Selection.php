<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use Magento\Framework\Exception\LocalizedException;

class Selection
{
    /**
     * Require the same purchase parameters in the POST body and the native controller.
     *
     * @param array $post
     * @param array $params
     * @return bool
     */
    public function matchesRequest(array $post, array $params): bool
    {
        $allowed = [
            'product', 'qty', 'super_attribute', 'kk_quickview', 'form_key',
            'options', 'super_group', 'links', 'bundle_option', 'bundle_option_qty'
        ];
        if (array_diff(array_keys($params), $allowed) || array_diff(array_keys($post), $allowed)
            || !is_string($post['product'] ?? null) || !preg_match('/^[1-9][0-9]{0,9}$/D', $post['product'])
        ) {
            return false;
        }
        ksort($post);
        ksort($params);
        return $post === $params;
    }

    /**
     * Check the saved option IDs independent of field order.
     *
     * @param array $requested
     * @param array $saved
     * @return bool
     */
    public function matchesOptions(array $requested, array $saved): bool
    {
        foreach ($saved as $value) {
            if (!is_string($value) && !is_int($value)) {
                return false;
            }
        }
        ksort($requested);
        ksort($saved);
        return $requested === array_map('strval', $saved);
    }

    /**
     * Compare the complete selection to the current list of purchasable variants.
     *
     * @param array $preview
     * @param mixed $attributes
     * @param mixed $quantity
     * @return string
     */
    public function price(array $preview, mixed $attributes, mixed $quantity): string
    {
        $purchase = $preview['purchase'] ?? null;
        if (!$purchase) {
            throw new LocalizedException(__('This item is no longer available here. Check the product page.'));
        }
        if (!is_string($quantity) || !preg_match('/^[1-9][0-9]{0,8}$/D', $quantity)) {
            throw new LocalizedException(__('Enter a positive whole number.'));
        }
        $limits = $purchase['quantity'];
        $price = $preview['price'] ?? '';
        if ($purchase['choices'] || $attributes !== []) {
            $variant = $this->variant($purchase['choices']['variants'] ?? [], $attributes);
            $price = $variant['price'];
            $limits = $variant['quantity'] ?? $limits;
        }
        $this->checkQuantity((int)$quantity, $limits);
        $best = INF;
        foreach ($variant['tiers'] ?? $purchase['tiers'] ?? [] as $tier) {
            if ($tier['qty'] <= (int)$quantity && $tier['amount'] < $best) {
                $best = $tier['amount'];
                $price = $tier['price'];
            }
        }
        return $price;
    }

    /**
     * Identify the exact salable combination before applying its order limits.
     *
     * @param array $variants
     * @param mixed $attributes
     * @return array
     */
    private function variant(array $variants, mixed $attributes): array
    {
        if (is_array($attributes)) {
            foreach ($variants as $variant) {
                if ($this->matchesOptions($attributes, $variant['selection'])) {
                    return $variant;
                }
            }
        }
        throw new LocalizedException(__('Choose an available value for every option.'));
    }

    /**
     * Validate before the native cart can silently adjust an entered quantity.
     *
     * @param int $quantity
     * @param array $limits
     * @return void
     */
    private function checkQuantity(int $quantity, array $limits): void
    {
        if ($quantity < $limits['min']) {
            throw new LocalizedException(__('Order at least %1 units.', $limits['min']));
        }
        if ($quantity > $limits['max']) {
            throw new LocalizedException(__('Order at most %1 units.', $limits['max']));
        }
        if ($quantity % $limits['step'] !== 0) {
            throw new LocalizedException(__('Order in multiples of %1.', $limits['step']));
        }
    }
}
