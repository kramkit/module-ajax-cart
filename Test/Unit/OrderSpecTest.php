<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\BundleOptions;
use KramKit\AjaxCart\Model\Cart\OrderSpec;
use KramKit\AjaxCart\Model\Cart\Selection;
use KramKit\AjaxCart\Model\CustomOptions;
use KramKit\AjaxCart\Model\ProductSet;
use KramKit\AjaxCart\Model\Quantity;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\Option;
use Magento\Tax\Helper\Data as Tax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrderSpecTest extends TestCase
{
    public function testGroupedOrderExpectsOnlySelectedChildProductsAndBindsTotal(): void
    {
        $preview = $this->preview(['members' => [
            ['id' => '21', 'label' => 'Coffee filters', 'amount' => 5.50,
                'quantity' => ['min' => 2, 'max' => 8, 'step' => 2]],
            ['id' => '22', 'label' => 'Glass jar', 'amount' => 8.25,
                'quantity' => ['min' => 1, 'max' => 3, 'step' => 1]],
            ['id' => '23', 'label' => 'Spoon', 'amount' => 3.0,
                'quantity' => ['min' => 1, 'max' => 3, 'step' => 1]]
        ]]);
        $order = $this->order($this->formattedPrice(30.25, '$30.25'));

        self::assertSame([
            'expected' => [21 => 4, 22 => 1],
            'price' => '$30.25',
            'amount' => '30.25'
        ], $order->prepare($preview, ['qty' => '1', 'super_group' => [21 => '4', 22 => '1', 23 => '0']]));
    }

    public function testDownloadableOrderExpectsParentProductAndBindsConfiguredPrice(): void
    {
        $preview = $this->preview(['amount' => 12.25, 'links' => [
            ['id' => '41', 'label' => 'Setup', 'amount' => 5.25],
            ['id' => '42', 'label' => 'Reference', 'amount' => 7.25],
            ['id' => '43', 'label' => 'Appendix', 'amount' => 2.50]
        ]]);
        $order = $this->order($this->formattedPrice(20.0, '$20.00'));

        self::assertSame([
            'expected' => [10 => 1],
            'price' => '$20.00',
            'amount' => '20.00'
        ], $order->prepare($preview, ['qty' => '1', 'links' => ['43', '41']]));
    }

    public static function injectedSelections(): array
    {
        return [
            'custom options on simple' => [[], ['options' => [4 => '6']]],
            'bundle option on simple' => [[], ['bundle_option' => [4 => '6']]],
            'bundle quantity on simple' => [[], ['bundle_option_qty' => [4 => '2']]],
            'download on simple' => [[], ['links' => ['41']]],
            'group members on simple' => [[], ['super_group' => [21 => '2']]],
            'variant on simple' => [[], ['super_attribute' => [4 => '6']]],
            'empty options on simple' => [[], ['options' => []]],
            'null bundle option on simple' => [[], ['bundle_option' => null]],
            'links on all-links download' => [['links' => [], 'amount' => 10.0], ['links' => ['41']]],
            'group members on separate download' => [
                ['links' => [['id' => '41', 'amount' => 2.5]], 'amount' => 10.0],
                ['links' => ['41'], 'super_group' => [21 => '2']]
            ],
            'download on grouped product' => [
                ['members' => [['id' => '21', 'amount' => 5.0, 'quantity' => ['min' => 1, 'max' => 2, 'step' => 1]]]],
                ['super_group' => [21 => '2'], 'links' => ['41']]
            ]
        ];
    }

    #[DataProvider('injectedSelections')]
    public function testRejectsFieldsTheProductDidNotOffer(array $configuration, array $post): void
    {
        $prices = $this->createMock(UnitPrice::class);
        $prices->expects(self::never())->method('format');
        $this->expectException(LocalizedException::class);
        $this->order($prices)->prepare($this->preview($configuration), ['qty' => '1'] + $post);
    }

    public static function persistedDownloads(): array
    {
        return [
            'same IDs in a different order' => ['41,43', true],
            'only first ID' => ['41', false],
            'another ID' => ['41,42', false],
            'extra ID' => ['41,42,43', false],
            'duplicate ID' => ['41,41', false],
            'missing option' => [null, false]
        ];
    }

    #[DataProvider('persistedDownloads')]
    public function testDownloadConfirmationMatchesNativeLinkOption(?string $persisted, bool $expected): void
    {
        $selected = ['links' => ['43', '41']];
        $purchase = ['links' => [['id' => '41'], ['id' => '42'], ['id' => '43']]];
        $line = $this->createMock(Item::class);
        // The buy request can still contain the requested selections after the native link option has changed.
        $line->method('getBuyRequest')->willReturn(new DataObject($selected));
        $line->expects(self::once())->method('getOptionByCode')->with('downloadable_link_ids')
            ->willReturn($persisted === null ? null : $this->option('downloadable_link_ids', $persisted));

        self::assertSame(
            $expected,
            $this->order($this->createStub(UnitPrice::class))->matches($purchase, $selected, $line)
        );
    }

    #[DataProvider('persistedDownloads')]
    public function testIncludedLinksMustAlsoMatchTheSavedSelection(?string $persisted, bool $expected): void
    {
        $line = $this->createMock(Item::class);
        $line->method('getBuyRequest')->willReturn(new DataObject());
        $line->expects(self::once())->method('getOptionByCode')->with('downloadable_link_ids')
            ->willReturn($persisted === null ? null : $this->option('downloadable_link_ids', $persisted));
        $purchase = ['links' => [], 'includedLinks' => ['43', '41']];
        self::assertSame($expected, $this->order($this->createStub(UnitPrice::class))->matches($purchase, [], $line));
    }

    public function testFingerprintIgnoresRawBuyRequestAndBindsSavedConfiguration(): void
    {
        $order = $this->order($this->createStub(UnitPrice::class));
        $selection = $this->option('downloadable_link_ids', '41,43');
        $source = $this->option('product_type', 'downloadable');
        $original = $this->line([$source, $this->option('info_buyRequest', '{"private":"first"}'), $selection]);
        $reordered = $this->line([$selection, $source, $this->option('info_buyRequest', '{"private":"second"}')]);
        $changed = $this->line([$source, $this->option('downloadable_link_ids', '41')]);

        self::assertSame($order->fingerprint($original), $order->fingerprint($reordered));
        self::assertNotSame($order->fingerprint($original), $order->fingerprint($changed));
    }

    private function formattedPrice(float $amount, string $display): UnitPrice
    {
        $prices = $this->createMock(UnitPrice::class);
        $prices->expects(self::once())->method('format')->with($amount)->willReturn($display);
        return $prices;
    }

    private function order(UnitPrice $prices): OrderSpec
    {
        $sets = new ProductSet(
            $this->createStub(ProductRepositoryInterface::class),
            $prices,
            new Quantity(),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(Session::class),
            $this->createStub(Tax::class)
        );
        return new OrderSpec(
            new Selection(),
            $this->createStub(CustomOptions::class),
            $this->createStub(BundleOptions::class),
            $sets,
            $prices
        );
    }

    private function preview(array $configuration): array
    {
        return ['id' => 10, 'price' => '$12.25', 'purchase' => $configuration + [
            'choices' => [], 'quantity' => ['min' => 1, 'max' => 1, 'step' => 1]
        ]];
    }

    private function line(array $options): Item
    {
        $item = $this->createStub(Item::class);
        $item->method('getOptions')->willReturn($options);
        return $item;
    }

    private function option(string $code, string $value): Option
    {
        $option = $this->createStub(Option::class);
        $option->method('__call')->willReturnMap([['getCode', [], $code]]);
        $option->method('getValue')->willReturn($value);
        return $option;
    }
}
