<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\BundleOptions;
use KramKit\AjaxCart\Model\Cart\OrderSpec;
use KramKit\AjaxCart\Model\Cart\Selection;
use KramKit\AjaxCart\Model\Cart\VariantEdit;
use KramKit\AjaxCart\Model\CustomOptions;
use KramKit\AjaxCart\Model\PreviewData;
use KramKit\AjaxCart\Model\ProductSet;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Catalog\Model\Product;
use Magento\Checkout\Model\Cart;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class VariantEditTest extends TestCase
{
    private const CURRENT = [12 => '6', 20 => '9'];
    private const TARGET = [12 => '7', 20 => '9'];
    private const LINE = ['id' => 11, 'product' => 50, 'qty' => 2.0, 'selection' => self::CURRENT];
    private const INPUT = [
        'intent' => 'variant', 'form_key' => 'key', 'item' => '11', 'version' => 'version',
        'qty' => '4', 'super_attribute' => self::TARGET, 'price' => '21,00 €'
    ];

    /** @var Cart&MockObject */
    private Cart $cart;

    /** @var PreviewData */
    private PreviewData $previews;

    /** @var OrderSpec */
    private OrderSpec $spec;

    /** @var VariantEdit */
    private VariantEdit $service;

    protected function setUp(): void
    {
        $this->cart = $this->createMock(Cart::class);
        $this->previews = $this->createStub(PreviewData::class);
        $selection = new Selection();
        $this->spec = new OrderSpec(
            $selection,
            $this->createStub(CustomOptions::class),
            $this->createStub(BundleOptions::class),
            $this->createStub(ProductSet::class),
            $this->createStub(UnitPrice::class)
        );
        $this->service = new VariantEdit($this->cart, $this->previews, $selection, $this->spec, new Json());
    }

    public function testSelectionComesFromTheConfigurableQuoteOption(): void
    {
        $this->cart->expects(self::never())->method('updateItem');
        $item = $this->item(11, [20 => 9, 12 => 6], 2);
        self::assertSame(self::CURRENT, $this->service->selection($item));
    }

    public static function ineligibleSelections(): array
    {
        return [
            'simple quote product' => [self::CURRENT, false, [], 'simple'],
            'catalog options' => [self::CURRENT, true, [], 'configurable'],
            'quote options' => [self::CURRENT, false, ['option_ids' => '4'], 'configurable'],
            'integration options' => [self::CURRENT, false, ['third_party_option' => '8'], 'configurable'],
            'nonpositive id' => [[0 => '6'], false, [], 'configurable'],
            'nonpositive value' => [[12 => '0'], false, [], 'configurable'],
            'nested value' => [[12 => ['6']], false, [], 'configurable']
        ];
    }

    #[DataProvider('ineligibleSelections')]
    public function testUnsupportedLinesExposeNoAttributeSelection(
        array $attributes,
        bool $catalogOptions,
        array $quoteOptions,
        string $type
    ): void {
        $this->cart->expects(self::never())->method('updateItem');
        $item = $this->item(11, $attributes, 2, $catalogOptions, $quoteOptions, $type);
        self::assertSame([], $this->service->selection($item));
    }

    public function testPriceChangesReturnTheTierForTheExplicitQuantityBeforeUpdating(): void
    {
        $quote = $this->quote($this->item(11, self::CURRENT, 2));
        $this->previews->method('get')->willReturnMap([[50, false, false, $this->preview()]]);
        $this->cart->expects(self::never())->method('updateItem');
        $this->cart->expects(self::never())->method('save');

        self::assertSame(
            ['state' => 'price', 'price' => '21,00 €'],
            $this->service->apply($quote, self::LINE, array_replace(self::INPUT, ['price' => '24,00 €']))
        );
    }

    public function testDuplicateCombinationIsRejectedBeforeNativeMerge(): void
    {
        $quote = $this->quote($this->item(11, self::CURRENT, 2), $this->item(12, [20 => 9, 12 => 7], 2));
        $this->previews->method('get')->willReturn($this->preview());
        $this->cart->expects(self::never())->method('updateItem');
        $this->cart->expects(self::never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('This option combination is already in your cart.');
        $this->service->apply($quote, self::LINE, self::INPUT);
    }

    public static function invalidRequests(): array
    {
        return [
            'custom price' => [['custom_price' => '0.01']],
            'custom option' => [['options' => []]],
            'partial selection' => [['super_attribute' => [12 => '7']]],
            'off-step quantity' => [['qty' => '3']],
            'fractional quantity' => [['qty' => '2.5']]
        ];
    }

    #[DataProvider('invalidRequests')]
    public function testInvalidRequestCannotReachNativeUpdate(array $input): void
    {
        $quote = $this->quote($this->item(11, self::CURRENT, 2));
        $this->previews->method('get')->willReturn($this->preview());
        $this->cart->expects(self::never())->method('updateItem');
        $this->cart->expects(self::never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->service->apply($quote, self::LINE, array_replace(self::INPUT, $input));
    }

    public function testNativeReplacementReturnsTheSavedItemIdAndFingerprint(): void
    {
        $current = $this->item(11, self::CURRENT, 2);
        $other = $this->item(12, [12 => '8', 20 => '9'], 2);
        $updated = $this->item(13, self::TARGET, 4);
        $quote = $this->createStub(Quote::class);
        $quote->method('getItemById')->willReturnMap([[11, $current]]);
        $quote->method('getAllVisibleItems')->willReturn([$current, $other], [$updated, $other], [$updated, $other]);
        $this->previews->method('get')->willReturn($this->preview());
        $this->cart->expects(self::once())->method('updateItem')
            ->with(11, ['id' => 11, 'qty' => 4, 'super_attribute' => self::TARGET])->willReturn($updated);
        $this->cart->expects(self::once())->method('save');

        self::assertSame([
            'state' => 'updated', 'line' => 13, 'product' => 50,
            'variant' => $this->spec->fingerprint($updated), 'qty' => 4, 'previous' => 11
        ], $this->service->apply($quote, self::LINE, self::INPUT));
    }

    public function testUnexpectedNativeMergePreventsSave(): void
    {
        $current = $this->item(11, self::CURRENT, 2);
        $other = $this->item(12, [12 => '8', 20 => '9'], 2);
        $updated = $this->item(13, self::TARGET, 4);
        $quote = $this->createStub(Quote::class);
        $quote->method('getItemById')->willReturn($current);
        $quote->method('getAllVisibleItems')->willReturn([$current, $other], [$updated]);
        $this->previews->method('get')->willReturn($this->preview());
        $this->cart->expects(self::once())->method('updateItem')->willReturn($updated);
        $this->cart->expects(self::never())->method('save');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Could not change the options without changing another cart item.');
        $this->service->apply($quote, self::LINE, self::INPUT);
    }

    public function testQuantityChangedDuringSaveThrowsInsideTheTransaction(): void
    {
        $current = $this->item(11, self::CURRENT, 2);
        $updated = $this->item(13, self::TARGET, 4, savedQty: 3);
        $quote = $this->createStub(Quote::class);
        $quote->method('getItemById')->willReturn($current);
        $quote->method('getAllVisibleItems')->willReturn([$current], [$updated], [$updated]);
        $this->previews->method('get')->willReturn($this->preview());
        $this->cart->expects(self::once())->method('updateItem')->willReturn($updated);
        $this->cart->expects(self::once())->method('save');

        $this->expectException(LocalizedException::class);
        $this->service->apply($quote, self::LINE, self::INPUT);
    }

    private function item(
        int $id,
        array $attributes,
        int $qty,
        bool $catalogOptions = false,
        array $quoteOptions = [],
        string $type = 'configurable',
        ?int $savedQty = null
    ): Item {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn($type);
        $product->method('getOptions')->willReturn($catalogOptions ? [new DataObject()] : []);
        $simple = $this->createStub(Product::class);
        $simple->method('getTypeId')->willReturn('simple');
        $child = $this->createStub(Item::class);
        $child->method('getData')->willReturnMap([['product', null, $simple]]);
        $child->method('getOptionsByCode')->willReturn([]);
        $child->method('__call')->willReturnMap([['getProductId', [], 99]]);

        $codes = ['attributes' => (new Json())->serialize($attributes), 'simple_product' => '99'] + $quoteOptions;
        $options = [];
        foreach ($codes as $code => $value) {
            $options[$code] = new DataObject(['code' => $code, 'value' => $value]);
        }

        $item = $this->createStub(Item::class);
        $item->method('getId')->willReturn($id);
        $quantity = $item->method('getQty');
        if ($savedQty === null) {
            $quantity->willReturn($qty);
        } else {
            $quantity->willReturn($qty, $savedQty);
        }
        $item->method('__call')->willReturnMap([['getProductId', [], 50]]);
        $item->method('getData')->willReturnMap([['product', null, $product]]);
        $item->method('getChildren')->willReturn([$child]);
        $item->method('getOptions')->willReturn(array_values($options));
        $item->method('getOptionsByCode')->willReturn($options);
        $item->method('getOptionByCode')->willReturnCallback(static fn (string $code) => $options[$code] ?? null);
        $item->method('getBuyRequest')->willReturn(new DataObject(['super_attribute' => $attributes]));
        return $item;
    }

    private function quote(Item ...$items): Quote
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getItemById')->willReturn($items[0]);
        $quote->method('getAllVisibleItems')->willReturn($items);
        return $quote;
    }

    private function preview(): array
    {
        return ['purchase' => [
            'quantity' => ['min' => 1, 'max' => 20, 'step' => 1],
            'choices' => ['variants' => [[
                'selection' => self::TARGET,
                'price' => '24,00 €',
                'tiers' => [['qty' => 4, 'amount' => 21, 'price' => '21,00 €']],
                'quantity' => ['min' => 2, 'max' => 8, 'step' => 2]
            ]]]
        ]];
    }
}
