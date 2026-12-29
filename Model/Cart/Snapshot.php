<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Model\Summary;
use KramKit\AjaxCart\Model\UnitPrice;
use KramKit\AjaxCart\Model\VariantMedia;
use Magento\Checkout\CustomerData\ItemPoolInterface;
use Magento\Checkout\Model\Session;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Api\CartRepositoryInterfaceFactory;
use Magento\Quote\Model\Quote;

class Snapshot
{
    /**
     * @param Session $session
     * @param CartRepositoryInterfaceFactory $repositories
     * @param ItemPoolInterface $pool
     * @param Settings $settings
     * @param VariantMedia $media
     * @param Summary $summary
     * @param UnitPrice $prices
     * @param Checkout $checkout
     * @param OrderSpec $spec
     * @param PriceCurrencyInterface $currency
     * @param LineQuantity $quantities
     * @param VariantEdit $variants
     */
    public function __construct(
        private readonly Session $session,
        private readonly CartRepositoryInterfaceFactory $repositories,
        private readonly ItemPoolInterface $pool,
        private readonly Settings $settings,
        private readonly VariantMedia $media,
        private readonly Summary $summary,
        private readonly UnitPrice $prices,
        private readonly Checkout $checkout,
        private readonly OrderSpec $spec,
        private readonly PriceCurrencyInterface $currency,
        private readonly LineQuantity $quantities,
        private readonly VariantEdit $variants
    ) {
    }

    /**
     * A separate repository avoids returning an unsaved object after a failed mutation.
     *
     * @return Quote
     */
    public function fresh(): Quote
    {
        $owned = $this->session->getQuote();
        if (!$owned->getId()) {
            return $owned;
        }

        $quote = $this->repositories->create()->getActive((int)$owned->getId());
        if ((int)$quote->getCustomerId() !== (int)$owned->getCustomerId()) {
            throw new NoSuchEntityException(__('Reopen your cart to continue.'));
        }
        $quote->setStore($owned->getStore());
        return $quote;
    }

    /**
     * Return only visible lines and display values. Never expose a quote ID or the buy request.
     *
     * @param Quote $quote
     * @return array
     */
    public function read(Quote $quote): array
    {
        $items = [];
        $visible = true;
        $lines = $quote->getAllVisibleItems();
        $quantityRules = $this->settings->drawer() ? $this->quantities->forItems($lines) : [];
        foreach ($lines as $item) {
            $data = $this->pool->getItemData($item);
            $product = $item->getProduct();
            $hidden = !empty($data['canApplyMsrp']) || !$this->prices->mayDisplay($product);
            $visible = $visible && !$hidden;
            $options = [];
            foreach ($data['options'] ?? [] as $option) {
                if (is_scalar($option['value'] ?? null)) {
                    $options[] = $this->summary->plain((string)$option['label'] . ' · ' . $option['value']);
                }
            }
            $id = (int)$item->getId();
            $line = [
                'id' => $id,
                'product' => (int)$item->getProductId(),
                'name' => (string)$item->getName(),
                'options' => $options,
                'qty' => (float)$item->getQty(),
                'variant' => $this->spec->fingerprint($item),
                'price' => $hidden ? '' : $this->summary->plain((string)$data['product_price']),
                'image' => $this->media->cartImage($item, (string)($data['product_image']['src'] ?? '')),
                'notice' => $this->summary->plain((string)$item->getMessage()),
                'editable' => !$hidden && isset($quantityRules[$id])
            ];
            if ($line['editable']) {
                $line['quantity'] = $quantityRules[$id];
            }
            if (!$hidden && $options && !empty($data['is_visible_in_site_visibility'])
                && is_string($data['configure_url'] ?? null) && $data['configure_url'] !== ''
            ) {
                $line['configure'] = $data['configure_url'];
                if ($line['editable'] && $item->getProductType() === 'configurable') {
                    $selection = $this->variants->selection($item);
                    if ($selection) {
                        $line['selection'] = $selection;
                    }
                }
            }
            $items[] = $line;
        }

        $state = [
            'items' => $items,
            'subtotal' => $visible ? $this->currency->format((float)$quote->getSubtotal(), false) : '',
            'total' => $visible ? $this->currency->format((float)$quote->getGrandTotal(), false) : ''
        ];
        if ($items && $visible && $this->settings->checkout() && $this->checkout->allowed($quote)) {
            $state['checkout'] = true;
        }
        if ($this->settings->coupons()) {
            $state['coupon'] = (string)$quote->getCouponCode();
        }
        $discount = (float)$quote->getSubtotal() - (float)$quote->getSubtotalWithDiscount();
        if ($visible && $discount > 0 && $quote->getSubtotalWithDiscount() !== null) {
            $state['discount'] = $this->currency->format($discount, false);
        }
        if ($items && !$quote->getIsVirtual()) {
            $shipping = $quote->getShippingAddress();
            if ($shipping->getShippingMethod() && $shipping->getCountryId()
                && $shipping->getShippingRateByCode($shipping->getShippingMethod())
                && $shipping->getShippingAmount() !== null && (float)$shipping->getShippingAmount() === 0.0
            ) {
                $state['freeShipping'] = true;
            }
        }
        $state['version'] = hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
        return $state;
    }
}
