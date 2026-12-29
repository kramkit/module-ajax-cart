<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Model\StockRegistryPreloader;

class VariantQuantity
{
    /**
     * @param StockRegistryPreloader $stock
     * @param Quantity $quantity
     */
    public function __construct(
        private readonly StockRegistryPreloader $stock,
        private readonly Quantity $quantity
    ) {
    }

    /**
     * Return configured purchase limits for the eligible children of a storefront product.
     *
     * @param Product $parent
     * @param int[] $childIds
     * @return array<int, array{min: int, max: int, step: int}>
     */
    public function forChildren(Product $parent, array $childIds): array
    {
        $parentLimits = $this->quantity->limits($parent->getExtensionAttributes()?->getStockItem());
        if (!$parentLimits || !$childIds) {
            return [];
        }

        // Magento stores shared purchase rules in legacy stock items and resolves inherited settings in the store.
        $limits = [];
        foreach ($this->stock->preloadStockItems($childIds) as $item) {
            $childLimits = $this->quantity->limits($item);
            $combined = $childLimits ? $this->intersect($parentLimits, $childLimits) : null;
            if ($combined) {
                $limits[(int)$item->getProductId()] = $combined;
            }
        }
        return $limits;
    }

    /**
     * A quantity must be a multiple of both increments and fall inside both purchase limits.
     *
     * @param array{min:int,max:int,step:int} $parent
     * @param array{min:int,max:int,step:int} $child
     * @return array{min: int, max: int, step: int}|null
     */
    public function intersect(array $parent, array $child): ?array
    {
        $minimum = max($parent['min'], $child['min']);
        $maximum = min($parent['max'], $child['max']);
        $left = $parent['step'];
        $right = $child['step'];
        while ($right !== 0) {
            [$left, $right] = [$right, $left % $right];
        }

        $factor = intdiv($parent['step'], $left);
        $last = intdiv($maximum, $child['step']);
        if ($minimum > $maximum || $factor > $last) {
            return null;
        }
        $step = $factor * $child['step'];
        $first = intdiv($minimum - 1, $step) + 1;
        if ($first > intdiv($maximum, $step)) {
            return null;
        }
        return ['min' => $first * $step, 'max' => $maximum, 'step' => $step];
    }
}
