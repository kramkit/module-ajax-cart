<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\BundleOptions;
use KramKit\AjaxCart\Model\Cart\Selection;
use KramKit\AjaxCart\Model\Choices;
use KramKit\AjaxCart\Model\CustomOptions;
use KramKit\AjaxCart\Model\PreviewData;
use KramKit\AjaxCart\Model\ProductSet;
use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\ReviewSummary;
use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Model\Summary;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Catalog\Api\Data\ProductExtensionInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Helper\Product as Visibility;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PreviewDataTest extends TestCase
{
    public static function purchaseCases(): array
    {
        return [
            'one simple unit' => ['simple', false, '1', false, false, '$12.25'],
            'one virtual unit' => ['virtual', false, '1', false, false, '$12.25'],
            'quantity tier applies' => ['simple', false, '2', false, true, '$9.50'],
            'storefront preview includes tiers' => ['simple', false, '1', true, true, '$12.25'],
            'tiered custom options stay ineligible' => ['simple', true, '1', false, true, null]
        ];
    }

    #[DataProvider('purchaseCases')]
    public function testBuildsTiersOnlyWhenTheyCanAffectPurchase(
        string $type,
        bool $hasOptions,
        string $qty,
        bool $withDetails,
        bool $includeTiers,
        ?string $expectedPrice
    ): void {
        $stock = $this->createStub(StockItemInterface::class);
        $stock->method('getMaxSaleQty')->willReturn(20);
        $attributes = $this->createStub(ProductExtensionInterface::class);
        $attributes->method('getStockItem')->willReturn($stock);
        $product = $this->createStub(Product::class);
        $product->method('isSalable')->willReturn(true);
        $product->method('getWebsiteIds')->willReturn([1]);
        $product->method('getTypeId')->willReturn($type);
        $product->method('getOptions')->willReturn([]);
        $product->method('getExtensionAttributes')->willReturn($attributes);
        $product->method('__call')->willReturnMap([['getHasOptions', [], $hasOptions]]);

        $tiers = [['qty' => 2, 'amount' => 9.50, 'price' => '$9.50']];
        $prices = $this->createMock(UnitPrice::class);
        $prices->method('mayDisplay')->willReturn(true);
        $prices->expects($hasOptions ? self::never() : self::once())
            ->method('formatted')->with($product)->willReturn('$12.25');
        $prices->expects($includeTiers ? self::once() : self::never())
            ->method('tiers')->with($product)->willReturn($tiers);
        $custom = $this->createStub(CustomOptions::class);
        $custom->method('describe')->willReturn($hasOptions ? [['id' => '7']] : []);

        $preview = $this->preview($product, $prices, $custom);
        $data = $withDetails ? $preview->get(42) : $preview->get(42, false, $qty === '1');
        self::assertNotNull($data);
        if ($expectedPrice === null) {
            self::assertNull($data['purchase']);
            return;
        }

        self::assertSame(['min' => 1, 'max' => 20, 'step' => 1], $data['purchase']['quantity']);
        self::assertSame($includeTiers ? $tiers : null, $data['purchase']['tiers'] ?? null);
        self::assertSame($expectedPrice, (new Selection())->price($data, [], $qty));
    }

    private function preview(Product $product, UnitPrice $prices, CustomOptions $custom): PreviewData
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(3);
        $store->method('getWebsiteId')->willReturn(1);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->expects(self::once())->method('getById')->with(42, false, 3)->willReturn($product);
        $visibility = $this->createStub(Visibility::class);
        $visibility->method('canShow')->willReturn(true);
        $settings = $this->createStub(Settings::class);
        $settings->method('canAdd')->willReturn(true);
        $images = $this->createStub(Image::class);
        $images->method('init')->willReturnSelf();
        $images->method('getUrl')->willReturn('/fixture.jpg');

        return new PreviewData(
            $products,
            $stores,
            $visibility,
            $this->createStub(StockConfigurationInterface::class),
            $images,
            $settings,
            $prices,
            $this->createStub(Choices::class),
            new Quantity(),
            new Summary(),
            $custom,
            $this->createStub(ProductSet::class),
            $this->createStub(BundleOptions::class),
            $this->createStub(ReviewSummary::class)
        );
    }
}
