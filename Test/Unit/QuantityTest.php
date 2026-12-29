<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Quantity;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QuantityTest extends TestCase
{
    public static function scenarios(): array
    {
        return [
            'single unit' => [false, 1, 100, false, [1, 100, 1]],
            'round minimum to a pack' => [false, 7, 30, 6, [12, 30, 6]],
            'one pack' => [false, 1, 4, 4, [4, 4, 4]],
            'zero minimum' => [false, 0, 10, 0, [1, 10, 1]],
            'no multiple in range' => [false, 5, 7, 4, null],
            'decimal sale' => [true, 1, 12, 1, null],
            'fractional increment' => [false, 1, 12, 1.5, null],
            'negative increment' => [false, 1, 12, -1, null],
            'no valid quantity' => [false, 1, 0, 1, null]
        ];
    }

    #[DataProvider('scenarios')]
    public function testOrderLimits(bool $decimal, int $min, int $max, float|bool $step, ?array $expected): void
    {
        $stock = $this->createStub(StockItemInterface::class);
        $stock->method('getIsQtyDecimal')->willReturn($decimal);
        $stock->method('getQtyIncrements')->willReturn($step);
        $stock->method('getMinSaleQty')->willReturn($min);
        $stock->method('getMaxSaleQty')->willReturn($max);

        $result = (new Quantity())->limits($stock);
        self::assertSame($expected, $result === null ? null : array_values($result));
    }

    public function testMissingStockUsesTheFullProductPage(): void
    {
        self::assertNull((new Quantity())->limits(null));
    }
}
