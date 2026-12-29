<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Cart\LineQuantity;
use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\VariantQuantity;
use Magento\Catalog\Api\Data\ProductExtensionInterface;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Model\StockRegistryPreloader;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LineQuantityTest extends TestCase
{
    public function testOneBulkLoadResolvesTheActualChildOfEachConfigurableLine(): void
    {
        $stock = $this->createMock(StockRegistryPreloader::class);
        $stock->expects(self::once())->method('preloadStockItems')->with([101, 301, 201, 302, 102])->willReturn([
            $this->stockItem(101, 1, 50, 5),
            $this->stockItem(201, 7, 43, 4),
            $this->stockItem(301, 13, 42, 6),
            $this->stockItem(302, 4, 30, 8),
            $this->stockItem(102, 2, 20, 1)
        ]);

        $lines = [
            $this->line(1, 101, 'simple'),
            $this->line(2, 201, 'configurable', 24, [$this->line(3, 301, 'simple', 24)]),
            $this->line(4, 201, 'configurable', 8, [$this->line(5, 302, 'simple', 8)]),
            $this->line(6, 102, 'virtual', 2),
            $this->line(7, 101, 'simple', 10)
        ];

        self::assertSame([
            1 => ['min' => 5, 'max' => 50, 'step' => 5],
            2 => ['min' => 24, 'max' => 42, 'step' => 12],
            4 => ['min' => 8, 'max' => 30, 'step' => 8],
            6 => ['min' => 2, 'max' => 20, 'step' => 1],
            7 => ['min' => 5, 'max' => 50, 'step' => 5]
        ], $this->service($stock)->forItems($lines));
    }

    public function testMissingAndUnsupportedRulesKeepLinesOutOfDrawerEditing(): void
    {
        $stock = $this->createMock(StockRegistryPreloader::class);
        $stock->expects(self::once())->method('preloadStockItems')->with([101, 102, 301, 201, 302])->willReturn([
            $this->stockItem(102, 1, 50, 1, true),
            $this->stockItem(201, 7, 23, 4),
            $this->stockItem(302, 13, 23, 6)
        ]);

        $lines = [
            $this->line(1, 101, 'simple'),
            $this->line(2, 102, 'virtual'),
            $this->line(3, 201, 'configurable', 16, [$this->line(4, 301, 'simple', 16)]),
            $this->line(5, 201, 'configurable', 16, [$this->line(6, 302, 'simple', 16)]),
            $this->line(7, 202, 'configurable'),
            $this->line(8, 103, 'simple', 1.5),
            $this->line(9, 401, 'bundle'),
            $this->line(10, 104, 'simple', 2, [], true),
            $this->line(11, 203, 'configurable', 2, [$this->line(12, 303, 'simple', 2, [], true)])
        ];

        self::assertSame([], $this->service($stock)->forItems($lines));
    }

    public function testFreshParentAndChildNeedNoAdditionalStockLookup(): void
    {
        $stock = $this->createMock(StockRegistryPreloader::class);
        $stock->expects(self::never())->method('preloadStockItems');
        $child = $this->line(3, 301, 'simple', 4);
        $parent = $this->line(2, 201, 'configurable', 4, [$child]);
        $this->attach($child, $this->stockItem(301, 3, 20, 2));
        $this->attach($parent, $this->stockItem(201, 1, 30, 1));

        self::assertSame([
            2 => ['min' => 4, 'max' => 20, 'step' => 2]
        ], $this->service($stock)->forItems([$parent]));
    }

    public function testMismatchedStockFallsBackToOneBatchForMissingProductsOnly(): void
    {
        $stock = $this->createMock(StockRegistryPreloader::class);
        $stock->expects(self::once())->method('preloadStockItems')->with([301, 101])->willReturn([
            $this->stockItem(301, 3, 20, 2)
        ]);
        $child = $this->line(3, 301, 'simple', 4);
        $parent = $this->line(2, 201, 'configurable', 4, [$child]);
        $this->attach($child, $this->stockItem(201, 1, 30, 1));
        $this->attach($parent, $this->stockItem(201, 1, 30, 1));

        self::assertSame([
            2 => ['min' => 4, 'max' => 20, 'step' => 2]
        ], $this->service($stock)->forItems([$parent, $this->line(4, 101, 'simple')]));
    }

    private function attach(Item $item, StockItemInterface $stock): void
    {
        $attributes = $this->createStub(ProductExtensionInterface::class);
        $attributes->method('getStockItem')->willReturn($stock);
        $product = $this->createStub(Product::class);
        $product->method('getExtensionAttributes')->willReturn($attributes);
        $item->method('getData')->willReturnMap([['product', null, $product]]);
    }

    public function testAnEmptyCartSkipsTheStockLoad(): void
    {
        $stock = $this->createMock(StockRegistryPreloader::class);
        $stock->expects(self::never())->method('preloadStockItems');

        self::assertSame([], $this->service($stock)->forItems([]));
    }

    public static function targets(): array
    {
        return [
            'below minimum' => [12, 'Order at least 24 units.'],
            'minimum' => [24, null],
            'inside range but off step' => [25, 'Order in multiples of 12.'],
            'maximum' => [36, null],
            'above maximum' => [48, 'Order at most 36 units.']
        ];
    }

    #[DataProvider('targets')]
    public function testValidatesTheNewQuantityAgainstAllBounds(int $amount, ?string $error): void
    {
        $stock = $this->createMock(StockRegistryPreloader::class);
        $stock->expects(self::never())->method('preloadStockItems');
        if ($error !== null) {
            $this->expectException(LocalizedException::class);
            $this->expectExceptionMessage($error);
        }

        $this->service($stock)->validate(['min' => 24, 'max' => 36, 'step' => 12], $amount);
    }

    private function service(StockRegistryPreloader $stock): LineQuantity
    {
        $quantity = new Quantity();
        return new LineQuantity($stock, $quantity, new VariantQuantity($stock, $quantity));
    }

    private function line(
        int $id,
        int $product,
        string $type,
        int|float $qty = 1,
        array $children = [],
        bool $decimal = false
    ): Item {
        $item = $this->createStub(Item::class);
        $item->method('isDeleted')->willReturn(false);
        $item->method('getId')->willReturn($id);
        $item->method('getProductType')->willReturn($type);
        $item->method('getQty')->willReturn($qty);
        $item->method('getChildren')->willReturn($children);
        $item->method('__call')->willReturnMap([
            ['getProductId', [], $product],
            ['getIsQtyDecimal', [], $decimal]
        ]);
        return $item;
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
