<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Model\StockRegistryPreloader;

class QuickOffer
{
    /**
     * @param Quantity $quantity
     * @param UnitPrice $prices
     * @param StockRegistryPreloader $stock
     */
    public function __construct(
        private readonly Quantity $quantity,
        private readonly UnitPrice $prices,
        private readonly StockRegistryPreloader $stock
    ) {
    }

    /**
     * Check single-unit eligibility in one batch for visible, saleable recommendations.
     *
     * Catalog lists do not receive the quote collection's stock extension attributes.
     * The native add still rebuilds the purchase specification before saving.
     *
     * @param Product[] $products
     * @return array<int, array{offer: string, amount: float}>
     */
    public function pricesForOne(array $products): array
    {
        $plain = [];
        foreach ($products as $product) {
            if (in_array($product->getTypeId(), ['simple', 'virtual'], true)
                && !$product->getHasOptions() && !$product->getRequiredOptions() && !$product->getOptions()
            ) {
                $plain[(int)$product->getId()] = $product;
            }
        }
        if (!$plain) {
            return [];
        }

        $offers = [];
        foreach ($this->stock->preloadStockItems(array_keys($plain)) as $item) {
            $id = (int)$item->getProductId();
            $rules = $this->quantity->limits($item);
            if (isset($plain[$id]) && $rules && $rules['min'] === 1 && $rules['step'] === 1) {
                $amount = $this->prices->amount($plain[$id]);
                $offers[$id] = ['offer' => $this->prices->format($amount), 'amount' => round($amount, 2)];
            }
        }
        return $offers;
    }
}
