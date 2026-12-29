<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\CatalogInventory\Api\Data\StockItemInterface;

class Quantity
{
    /**
     * Return whole-unit limits. Keep decimal and unsatisfiable intervals on the product page.
     *
     * @param StockItemInterface|null $stock
     * @return array{min: int, max: int, step: int}|null
     */
    public function limits(?StockItemInterface $stock): ?array
    {
        if (!$stock || $stock->getIsQtyDecimal()) {
            return null;
        }
        $increment = (float)$stock->getQtyIncrements();
        if ($increment < 0 || floor($increment) !== $increment) {
            return null;
        }
        $step = max(1, (int)$increment);
        $minimum = max(1, (int)ceil((float)$stock->getMinSaleQty() / $step)) * $step;
        $maximum = (int)$stock->getMaxSaleQty();
        return $minimum <= $maximum ? ['min' => $minimum, 'max' => $maximum, 'step' => $step] : null;
    }
}
