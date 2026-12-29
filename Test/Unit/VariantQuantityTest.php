<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\VariantQuantity;
use Magento\Catalog\Api\Data\ProductExtensionInterface;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Model\StockRegistryPreloader;
use PHPUnit\Framework\TestCase;

class VariantQuantityTest extends TestCase
{
    public function testBulkLoadCombinesPurchaseRulesForEachVariant(): void
    {
        $extension = $this->createStub(ProductExtensionInterface::class);
        $extension->method('getStockItem')->willReturn($this->stockItem(42, 7, 43, 4));
        $parent = $this->createStub(Product::class);
        $parent->method('getExtensionAttributes')->willReturn($extension);
        $stock = $this->createMock(StockRegistryPreloader::class);
        $stock->expects(self::once())->method('preloadStockItems')->with([5, 6, 7, 8, 9, 10])->willReturn([
            $this->stockItem(5, 13, 35, 6),
            $this->stockItem(6, 4, 40, 8),
            $this->stockItem(7, 13, 23, 6),
            $this->stockItem(8, 1, 43, 11),
            $this->stockItem(9, 1, 30, 2, true)
        ]);

        self::assertSame([
            5 => ['min' => 24, 'max' => 35, 'step' => 12],
            6 => ['min' => 8, 'max' => 40, 'step' => 8]
        ], (new VariantQuantity($stock, new Quantity()))->forChildren($parent, [5, 6, 7, 8, 9, 10]));
    }

    public function testMissingParentLimitsAvoidStockLoad(): void
    {
        $parent = $this->createStub(Product::class);
        $parent->method('getExtensionAttributes')->willReturn(null);
        $stock = $this->createMock(StockRegistryPreloader::class);
        $stock->expects(self::never())->method('preloadStockItems');

        self::assertSame([], (new VariantQuantity($stock, new Quantity()))->forChildren($parent, [5]));
    }

    private function stockItem(int $id, int $min, int $max, int $step, bool $decimal = false): StockItemInterface
    {
        $stock = $this->createStub(StockItemInterface::class);
        $stock->method('getProductId')->willReturn($id);
        $stock->method('getIsQtyDecimal')->willReturn($decimal);
        $stock->method('getMinSaleQty')->willReturn($min);
        $stock->method('getMaxSaleQty')->willReturn($max);
        $stock->method('getQtyIncrements')->willReturn($step);
        return $stock;
    }
}
