<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Cart\QuickOffer;
use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Model\StockRegistryPreloader;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QuickOfferTest extends TestCase
{
    public static function offers(): array
    {
        return [
            'one unit' => ['simple', false, false, 17, 1, 1, false, true],
            'virtual' => ['virtual', false, false, 17, 1, 1, false, true],
            'optional field' => ['simple', true, false, 17, 1, 1, false, false],
            'required selection' => ['simple', false, true, 17, 1, 1, false, false],
            'configurable' => ['configurable', false, false, 17, 1, 1, false, false],
            'grouped' => ['grouped', false, false, 17, 1, 1, false, false],
            'missing stock' => ['simple', false, false, null, 1, 1, false, false],
            'mismatched stock' => ['simple', false, false, 34, 1, 1, false, false],
            'fractional amount' => ['simple', false, false, 17, 1, 1, true, false],
            'packs' => ['simple', false, false, 17, 1, 3, false, false],
            'minimum' => ['simple', false, false, 17, 2, 1, false, false]
        ];
    }

    #[DataProvider('offers')]
    public function testPriceRequiresAPlainSingleUnit(
        string $type,
        bool $options,
        bool $required,
        ?int $stockId,
        int $min,
        int $step,
        bool $decimal,
        bool $eligible
    ): void {
        $stock = $this->createStub(StockItemInterface::class);
        $stock->method('getProductId')->willReturn($stockId);
        $stock->method('getMinSaleQty')->willReturn($min);
        $stock->method('getMaxSaleQty')->willReturn(10);
        $stock->method('getQtyIncrements')->willReturn($step);
        $stock->method('getIsQtyDecimal')->willReturn($decimal);
        $batch = $this->createMock(StockRegistryPreloader::class);
        $plain = in_array($type, ['simple', 'virtual'], true) && !$options && !$required;
        $batch->expects($plain ? self::once() : self::never())->method('preloadStockItems')
            ->with([17])->willReturn($stockId ? [$stock] : []);
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(17);
        $product->method('getTypeId')->willReturn($type);
        $product->method('getOptions')->willReturn([]);
        $product->method('__call')->willReturnMap([
            ['getHasOptions', [], $options],
            ['getRequiredOptions', [], $required]
        ]);
        $prices = $this->createMock(UnitPrice::class);
        $prices->expects($eligible ? self::once() : self::never())
            ->method('amount')->with($product)->willReturn(29.0);
        $prices->expects($eligible ? self::once() : self::never())
            ->method('format')->with(29.0)->willReturn('€29.00');
        $offers = new QuickOffer(new Quantity(), $prices, $batch);
        $expected = $eligible ? [17 => ['offer' => '€29.00', 'amount' => 29.0]] : [];
        self::assertSame($expected, $offers->pricesForOne([$product, $product]));
    }

    public function testQuickAddRequiresAllStoreSwitches(): void
    {
        $keys = ['enabled', 'allow_add', 'category', 'drawer', 'suggestions', 'quick_add'];
        foreach (array_merge([null], $keys) as $off) {
            $config = $this->createStub(ScopeConfigInterface::class);
            $config->method('isSetFlag')->willReturnCallback(static function ($path, $scope) use ($keys, $off) {
                self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
                return in_array(basename($path), $keys, true) && basename($path) !== $off;
            });
            self::assertSame($off === null, (new Settings($config))->quickAdd());
        }
    }
}
