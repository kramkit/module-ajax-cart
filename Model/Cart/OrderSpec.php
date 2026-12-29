<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\BundleOptions;
use KramKit\AjaxCart\Model\CustomOptions;
use KramKit\AjaxCart\Model\ProductSet;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote\Item;

class OrderSpec
{
    /**
     * @param Selection $selection
     * @param CustomOptions $custom
     * @param BundleOptions $bundles
     * @param ProductSet $sets
     * @param UnitPrice $prices
     */
    public function __construct(
        private readonly Selection $selection,
        private readonly CustomOptions $custom,
        private readonly BundleOptions $bundles,
        private readonly ProductSet $sets,
        private readonly UnitPrice $prices
    ) {
    }

    /**
     * Only accept fields offered by the current product. Recalculate every quoted amount.
     *
     * @param array $preview
     * @param array $post
     * @return array
     */
    public function prepare(array $preview, array $post): array
    {
        $price = $this->selection->price($preview, $post['super_attribute'] ?? [], $post['qty'] ?? null);
        $purchase = $preview['purchase'];
        foreach ([
            'options' => 'options',
            'bundle_option' => 'bundle',
            'bundle_option_qty' => 'bundle',
            'links' => 'links',
            'super_group' => 'members'
        ] as $key => $kind) {
            if (array_key_exists($key, $post) && empty($purchase[$kind])) {
                throw new LocalizedException(__('Review the available options and try again.'));
            }
        }
        $expected = [(int)$preview['id'] => (int)$post['qty']];
        $amount = null;
        if (isset($purchase['options'])) {
            $amount = $purchase['amount'] + $this->custom->validate($purchase['options'], $post['options'] ?? []);
        } elseif (isset($purchase['bundle'])) {
            $amount = $this->bundles->validate(
                $purchase['bundle'],
                $post['bundle_option'] ?? [],
                $post['bundle_option_qty'] ?? []
            );
        } elseif (!empty($purchase['links'])) {
            $amount = $purchase['amount'] + $this->sets->linkAmount($purchase['links'], $post['links'] ?? []);
        } elseif (isset($purchase['members'])) {
            $expected = $this->sets->ordered($purchase['members'], $post['super_group'] ?? []);
            $amount = 0;
            foreach ($purchase['members'] as $member) {
                $amount += ($expected[$member['id']] ?? 0) * $member['amount'];
            }
        }
        return [
            'expected' => $expected,
            'price' => $amount === null ? $price : $this->prices->format($amount),
            'amount' => $amount === null ? null : number_format($amount, 2, '.', '')
        ];
    }

    /**
     * Match the selected options against Magento's saved order configuration.
     *
     * @param array $purchase
     * @param array $post
     * @param Item $line
     * @return bool
     */
    public function matches(array $purchase, array $post, Item $line): bool
    {
        $saved = $line->getBuyRequest()->getData();
        if (isset($purchase['options'])) {
            $options = $post['options'] ?? [];
            foreach ($options as $id => $value) {
                if ($value !== '' && $value !== [] && !$line->getOptionByCode('option_' . $id)) {
                    return false;
                }
            }
            return $this->custom->matches($purchase['options'], $options, $saved['options'] ?? []);
        }
        if (isset($purchase['bundle'])) {
            return $this->bundles->matches($purchase['bundle'], $post, $saved);
        }
        if (isset($purchase['links'])) {
            $links = explode(',', (string)$line->getOptionByCode('downloadable_link_ids')?->getValue());
            $requested = $purchase['includedLinks'] ?? $post['links'] ?? [];
            sort($links);
            sort($requested);
            return $links === $requested;
        }
        return $this->selection->matchesOptions(
            $post['super_attribute'] ?? [],
            (array)($saved['super_attribute'] ?? [])
        );
    }

    /**
     * Bind a receipt to the product configuration without retaining shopper text.
     *
     * @param Item $line
     * @return string
     */
    public function fingerprint(Item $line): string
    {
        $parts = [];
        foreach ($line->getOptions() as $option) {
            if ($option->getCode() !== 'info_buyRequest') {
                $parts[$option->getCode()] = (string)$option->getValue();
            }
        }
        ksort($parts);
        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }
}
