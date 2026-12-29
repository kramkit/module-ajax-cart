<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

class Result
{
    /**
     * Never confirm an earlier receipt against a different or subsequently edited line.
     *
     * @param array $outcome
     * @param array $cart
     * @return array
     */
    public function reconcile(array $outcome, array $cart): array
    {
        if (in_array($outcome['state'], ['added', 'updated', 'removed'], true)) {
            $items = array_column($cart['items'], null, 'id');
            $confirmed = $outcome['confirmed'] ?? [$outcome];
            if (!$confirmed) {
                $outcome = ['state' => 'conflict'];
            }
            foreach ($confirmed as $expected) {
                $line = $items[$expected['line']] ?? null;
                $matches = $outcome['state'] === 'removed' ? $line === null :
                    $line !== null && $line['product'] === $expected['product']
                    && isset($line['variant'], $expected['variant'])
                    && $line['variant'] === $expected['variant']
                    && (float)$line['qty'] === (float)$expected['qty'];
                // A replacement must not leave both the old and new lines in the saved cart.
                if (!$matches || (isset($expected['previous']) && $expected['previous'] !== $expected['line']
                    && isset($items[$expected['previous']]))) {
                    $outcome = ['state' => 'conflict'];
                    break;
                }
            }
        }
        if (isset($outcome['couponHash'])) {
            if (!isset($cart['coupon']) || $outcome['couponHash'] !== hash('sha256', $cart['coupon'])) {
                $outcome = ['state' => 'conflict'];
            }
            unset($outcome['couponHash']);
        }
        if (isset($outcome['confirmed'])) {
            $outcome['lines'] = array_column($outcome['confirmed'], 'line');
            unset($outcome['confirmed']);
        }
        unset($outcome['variant'], $outcome['previous']);
        foreach (array_keys($cart['items']) as $key) {
            unset($cart['items'][$key]['variant']);
        }
        return $outcome + ['cart' => $cart];
    }
}
