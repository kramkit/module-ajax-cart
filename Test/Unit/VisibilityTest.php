<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\BundleOptions;
use KramKit\AjaxCart\Model\Choices;
use KramKit\AjaxCart\Model\CustomOptions;
use KramKit\AjaxCart\Model\ProductSet;
use KramKit\AjaxCart\Model\PreviewData;
use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\ReviewSummary;
use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Model\Summary;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Helper\Product as Visibility;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Msrp\Helper\Data as Msrp;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as Tax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VisibilityTest extends TestCase
{
    public static function unavailableProducts(): array
    {
        return [
            'catalog denied' => [false, [1], true],
            'another website' => [true, [2], true],
            'no website' => [true, [], true],
            'hide unavailable stock' => [true, ['1'], false]
        ];
    }

    #[DataProvider('unavailableProducts')]
    public function testNoPreviewForUnavailableProduct(bool $visible, array $websites, bool $salable): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(3);
        $store->method('getWebsiteId')->willReturn(1);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $product = $this->createStub(Product::class);
        $product->method('getWebsiteIds')->willReturn($websites);
        $product->method('isSalable')->willReturn($salable);
        $repository = $this->createMock(ProductRepositoryInterface::class);
        $repository->expects(self::once())->method('getById')->with(42, false, 3)->willReturn($product);
        $access = $this->createStub(Visibility::class);
        $access->method('canShow')->willReturn($visible);
        $inventory = $this->createStub(StockConfigurationInterface::class);
        $inventory->method('isShowOutOfStock')->willReturn(false);
        $image = $this->createMock(Image::class);
        $image->expects(self::never())->method('init');
        $prices = $this->createMock(UnitPrice::class);
        $prices->expects(self::never())->method('formatted');
        $preview = new PreviewData(
            $repository,
            $stores,
            $access,
            $inventory,
            $image,
            $this->createStub(Settings::class),
            $prices,
            $this->createStub(Choices::class),
            new Quantity(),
            new Summary(),
            $this->createStub(CustomOptions::class),
            $this->createStub(ProductSet::class),
            $this->createStub(BundleOptions::class),
            $this->createStub(ReviewSummary::class)
        );
        self::assertNull($preview->get(42));
    }

    public static function advertisedPrices(): array
    {
        return [
            'unassigned simple' => ['simple', null, false, true],
            'unassigned virtual' => ['virtual', null, false, true],
            'assigned including tiers' => ['simple', 20.0, false, false],
            'calculated minimum' => ['virtual', null, true, false],
            'composite policy' => ['configurable', null, false, false]
        ];
    }

    #[DataProvider('advertisedPrices')]
    public function testMapEligibility(string $type, ?float $value, bool $hidden, bool $expected): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn($type);
        $product->method('hasData')->willReturn(false);
        $product->method('getData')->willReturn($value);
        $msrp = $this->createStub(Msrp::class);
        $msrp->method('canApplyMsrp')->willReturn(true);
        $msrp->method('isMinimalPriceLessMsrp')->willReturn($hidden);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(false);
        $tax = $this->createStub(Tax::class);
        $tax->method('displayBothPrices')->willReturn(false);
        $policy = new UnitPrice($this->createStub(PriceCurrencyInterface::class), $msrp, $tax, $config);
        self::assertSame($expected, $policy->mayDisplay($product));
    }

    public static function priceCases(): array
    {
        return [
            'standard price' => [null, false, false, true],
            'explicitly shown' => [true, false, false, true],
            'price denied' => [false, false, false, false],
            'minimum advertised price' => [true, true, false, false],
            'both tax amounts' => [true, false, true, false],
            'fixed product tax' => [true, false, false, false, true]
        ];
    }

    #[DataProvider('priceCases')]
    public function testSinglePriceEligibility(
        ?bool $allowed,
        bool $protected,
        bool $dual,
        bool $expected,
        bool $fixedTax = false
    ): void {
        $product = $this->createStub(Product::class);
        $product->method('hasData')->willReturn($allowed !== null);
        $product->method('getData')->willReturn($allowed);
        $msrp = $this->createStub(Msrp::class);
        $msrp->method('canApplyMsrp')->willReturn($protected);
        $tax = $this->createStub(Tax::class);
        $tax->method('displayBothPrices')->willReturn($dual);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($fixedTax);
        $price = new UnitPrice($this->createStub(PriceCurrencyInterface::class), $msrp, $tax, $config);
        self::assertSame($expected, $price->mayDisplay($product));
    }
}
