<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Catalog\Pricing\Price\TierPrice;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Msrp\Helper\Data as Msrp;
use Magento\Tax\Helper\Data as Tax;

class UnitPrice
{
    /**
     * @param PriceCurrencyInterface $currency
     * @param Msrp $msrp
     * @param Tax $tax
     * @param ScopeConfigInterface $config
     */
    public function __construct(
        private readonly PriceCurrencyInterface $currency,
        private readonly Msrp $msrp,
        private readonly Tax $tax,
        private readonly ScopeConfigInterface $config
    ) {
    }

    /**
     * Keep hidden prices and complex price displays on the full product page.
     *
     * @param Product $product
     * @return bool
     */
    public function mayDisplay(Product $product): bool
    {
        return (!$product->hasData('can_show_price') || $product->getData('can_show_price'))
            && !$this->restricted($product)
            && !$this->tax->displayBothPrices()
            && !$this->config->isSetFlag('tax/weee/enable', ScopeInterface::SCOPE_STORE);
    }

    /**
     * Magento's applicability check can cover a whole product type even when an item has no MSRP.
     *
     * Keep composite and assigned MSRP prices on the product page, including lower quantity tiers.
     *
     * @param Product $product
     * @return bool
     */
    private function restricted(Product $product): bool
    {
        if (!$this->msrp->canApplyMsrp($product)) {
            return false;
        }
        return !in_array($product->getTypeId(), ['simple', 'virtual'], true)
            || (float)$product->getData('msrp') > 0
            || $this->msrp->isMinimalPriceLessMsrp($product);
    }

    /**
     * Format the adjusted catalog price in the current display currency.
     *
     * @param Product $product
     * @return string
     */
    public function formatted(Product $product): string
    {
        return $this->format($this->amount($product));
    }

    /**
     * Obtain the adjusted catalog amount in the storefront currency.
     *
     * @param Product $product
     * @return float
     */
    public function amount(Product $product): float
    {
        return (float)$product->getPriceInfo()->getPrice(FinalPrice::PRICE_CODE)->getAmount()->getValue();
    }

    /**
     * Use Magento currency formatting for price confirmations.
     *
     * @param float $amount
     * @return string
     */
    public function format(float $amount): string
    {
        return $this->currency->format($amount, false);
    }

    /**
     * Omit internal customer group IDs and expose only applicable price breaks.
     *
     * @param Product $product
     * @return array
     */
    public function tiers(Product $product): array
    {
        $tiers = [];
        foreach ($product->getPriceInfo()->getPrice(TierPrice::PRICE_CODE)->getTierPriceList() as $row) {
            $qty = (int)ceil((float)$row['price_qty']);
            $amount = (float)$row['price']->getValue();
            if ($qty > 1 && $amount >= 0) {
                $tiers[] = ['qty' => $qty, 'amount' => $amount, 'price' => $this->format($amount)];
            }
        }
        return $tiers;
    }
}
