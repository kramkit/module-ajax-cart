<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\ProductSet;
use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Session;
use Magento\Downloadable\Model\Link;
use Magento\Downloadable\Model\Product\Type as Downloadable;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Store\Model\Store;
use Magento\Tax\Helper\Data as Tax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductSetTest extends TestCase
{
    public function testGroupedQuantitiesUseEachMembersOwnPurchaseRules(): void
    {
        $service = $this->service();
        self::assertSame([21 => 4, 22 => 3], $service->ordered($this->members(), [21 => '4', 22 => '3']));
        self::assertSame([22 => 1], $service->ordered($this->members(), [21 => '0', 22 => '1']));
        self::assertSame([21 => 2], $service->ordered($this->members(), [21 => '2', 22 => '']));
    }

    public static function invalidGroupedSelections(): array
    {
        return [
            'scalar input' => ['4'],
            'empty input' => [[]],
            'only zeros' => [[21 => '0', 22 => '']],
            'unrelated member' => [[21 => '4', 99 => '1']],
            'unrelated member with zero' => [[21 => '4', 99 => '0']],
            'non-canonical ID' => [['021' => '4']],
            'nested quantity' => [[21 => ['4']]],
            'typed integer quantity' => [[21 => 4]],
            'below minimum' => [[21 => '1']],
            'above member maximum' => [[22 => '4']],
            'wrong pack size' => [[21 => '3']],
            'fractional quantity' => [[22 => '1.5']],
            'leading zero' => [[22 => '01']],
            'overlong quantity' => [[22 => '1000000000']]
        ];
    }

    #[DataProvider('invalidGroupedSelections')]
    public function testGroupedRejectsInvalidSelections(mixed $posted): void
    {
        $this->expectException(LocalizedException::class);
        $this->service()->ordered($this->members(), $posted);
    }

    public function testGroupedAllowsTwelveMembersAndExcludesUnavailableOnes(): void
    {
        $item = $this->createStub(Product::class);
        $item->method('getId')->willReturn(21);
        $item->method('getName')->willReturn('Coffee filters');
        $item->method('isSalable')->willReturn(true);
        $item->method('getTypeId')->willReturn('simple');
        $item->method('getWebsiteIds')->willReturn(['2']);
        $unavailable = $this->createStub(Product::class);
        $unavailable->method('isSalable')->willReturn(false);
        $grouped = $this->createStub(Grouped::class);
        $grouped->method('getAssociatedProducts')->willReturn(array_merge([$item], array_fill(0, 11, $unavailable)));
        $product = $this->product($grouped);
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->expects(self::once())->method('getById')->with(21, false, 3)->willReturn($item);
        $prices = $this->createStub(UnitPrice::class);
        $prices->method('mayDisplay')->willReturn(true);
        $prices->method('amount')->willReturn(5.0);
        $quantity = $this->createStub(Quantity::class);
        $quantity->method('limits')->willReturn(['min' => 2, 'max' => 8, 'step' => 2]);

        self::assertSame([$this->members()[0]], $this->service($products, $prices, $quantity)->members($product));
    }

    public function testGroupedRejectsOverLimitBeforeReadingMemberPrices(): void
    {
        $child = $this->createMock(Product::class);
        $child->expects(self::never())->method('isSalable');
        $type = $this->createStub(Grouped::class);
        $type->method('getAssociatedProducts')->willReturn(array_fill(0, 13, $child));
        $products = $this->createMock(ProductRepositoryInterface::class);
        $products->expects(self::never())->method('getById');

        self::assertNull($this->service($products)->members($this->product($type)));
    }

    public static function unsupportedGroupMembers(): array
    {
        return [
            'complex type' => ['bundle', false, [2], true, []],
            'custom options' => ['simple', true, [2], true, []],
            'different website' => ['simple', false, [1], true, []],
            'hidden price' => ['simple', false, [2], false, []],
            'tier price' => ['simple', false, [2], true, [['qty' => 2, 'amount' => 4.0]]]
        ];
    }

    #[DataProvider('unsupportedGroupMembers')]
    public function testUnsupportedGroupMembersRequireProductPage(
        string $typeId,
        bool $hasOptions,
        array $websites,
        bool $showPrice,
        array $tiers
    ): void {
        $item = $this->createStub(Product::class);
        $item->method('getId')->willReturn(21);
        $item->method('isSalable')->willReturn(true);
        $item->method('getTypeId')->willReturn($typeId);
        $item->method('getWebsiteIds')->willReturn($websites);
        $item->method('__call')->willReturnMap([['getHasOptions', [], $hasOptions]]);
        $grouped = $this->createStub(Grouped::class);
        $grouped->method('getAssociatedProducts')->willReturn([$item]);
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('getById')->willReturn($item);
        $prices = $this->createMock(UnitPrice::class);
        $prices->method('mayDisplay')->willReturn($showPrice);
        $prices->method('tiers')->willReturn($tiers);
        $prices->expects(self::never())->method('amount');
        $quantity = $this->createStub(Quantity::class);
        $quantity->method('limits')->willReturn(['min' => 1, 'max' => 8, 'step' => 1]);

        self::assertNull($this->service($products, $prices, $quantity)->members($this->product($grouped)));
    }

    public function testDownloadableOnlyExposesLinkLabelsAndAmounts(): void
    {
        $type = $this->createStub(Downloadable::class);
        $type->method('getLinks')->willReturn([$this->link(41, 2.5), $this->link(42, 0.0, '')]);
        $service = $this->service();
        $links = $service->downloads($this->product($type));

        self::assertSame([
            ['id' => '41', 'label' => 'Guía de instalación', 'amount' => 2.5],
            ['id' => '42', 'label' => 'Installation guide', 'amount' => 0.0]
        ], $links);
        self::assertSame(2.5, $service->linkAmount($links, ['42', '41']));
        self::assertSame([], $service->downloads($this->product($type, false)));
    }

    public static function invalidLinkSelections(): array
    {
        return [
            'scalar input' => ['41'],
            'empty input' => [[]],
            'download from another product' => [['41', '43']],
            'same download twice' => [['42', '42']],
            'too many selections' => [['41', '42', '42']],
            'non-list array' => [[41 => '41']],
            'nested selection' => [[['41']]],
            'typed integer ID' => [[41]],
            'non-canonical ID' => [['041']]
        ];
    }

    #[DataProvider('invalidLinkSelections')]
    public function testDownloadableRejectsInvalidSelections(mixed $posted): void
    {
        $links = [['id' => '41', 'amount' => 2.5], ['id' => '42', 'amount' => 0.0]];
        $this->expectException(LocalizedException::class);
        $this->service()->linkAmount($links, $posted);
    }

    public static function downloadLinkCounts(): array
    {
        return ['limit' => [32], 'above limit' => [33]];
    }

    #[DataProvider('downloadLinkCounts')]
    public function testDownloadLimitAppliesToProductsSoldWithAllLinks(int $count): void
    {
        $type = $this->createStub(Downloadable::class);
        $type->method('getLinks')->willReturn(array_fill(0, $count, $this->createStub(Link::class)));
        self::assertSame($count === 32 ? [] : null, $this->service()->downloads($this->product($type, false)));
    }

    public function testDownloadableRejectsNegativeLinkPrice(): void
    {
        $type = $this->createStub(Downloadable::class);
        $type->method('getLinks')->willReturn([$this->link(41, -0.01)]);
        self::assertNull($this->service()->downloads($this->product($type)));
    }

    private function product(Grouped|Downloadable $type, bool $separate = true): Product
    {
        $store = $this->createStub(Store::class);
        $store->method('getWebsiteId')->willReturn(2);
        $store->method('getCurrentCurrencyCode')->willReturn('USD');
        $store->method('getBaseCurrencyCode')->willReturn('USD');
        $product = $this->createStub(Product::class);
        $product->method('getTypeInstance')->willReturn($type);
        $product->method('getStore')->willReturn($store);
        $product->method('getStoreId')->willReturn(3);
        $product->method('__call')->willReturnMap([['getLinksPurchasedSeparately', [], $separate]]);
        return $product;
    }

    private function link(int $id, float $price, string $storeTitle = 'Guía de instalación'): Link
    {
        $link = $this->createStub(Link::class);
        $link->method('getId')->willReturn($id);
        $link->method('getPrice')->willReturn($price);
        $link->method('getTitle')->willReturn('Installation guide');
        $link->method('__call')->willReturnMap([['getStoreTitle', [], $storeTitle]]);
        return $link;
    }

    private function members(): array
    {
        return [
            ['id' => '21', 'label' => 'Coffee filters', 'amount' => 5.0,
                'quantity' => ['min' => 2, 'max' => 8, 'step' => 2]],
            ['id' => '22', 'label' => 'Glass jar', 'amount' => 8.5,
                'quantity' => ['min' => 1, 'max' => 3, 'step' => 1]]
        ];
    }

    private function service(
        ?ProductRepositoryInterface $products = null,
        ?UnitPrice $prices = null,
        ?Quantity $quantity = null
    ): ProductSet {
        return new ProductSet(
            $products ?? $this->createStub(ProductRepositoryInterface::class),
            $prices ?? $this->createStub(UnitPrice::class),
            $quantity ?? $this->createStub(Quantity::class),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(Session::class),
            $this->createStub(Tax::class)
        );
    }
}
