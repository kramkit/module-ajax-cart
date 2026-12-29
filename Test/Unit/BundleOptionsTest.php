<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\BundleOptions;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Bundle\Model\Option;
use Magento\Bundle\Model\Product\Type;
use Magento\Bundle\Model\ResourceModel\Option\Collection as OptionsCollection;
use Magento\Bundle\Model\ResourceModel\Selection\Collection as SelectionsCollection;
use Magento\Bundle\Pricing\Price\BundleSelectionFactory;
use Magento\Bundle\Pricing\Price\BundleSelectionPrice;
use Magento\Bundle\Pricing\Price\FinalPrice;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\TierPrice;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\PriceInfoInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as Tax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BundleOptionsTest extends TestCase
{
    private function service(): BundleOptions
    {
        return new BundleOptions(
            $this->createStub(BundleSelectionFactory::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(Tax::class),
            $this->createStub(UnitPrice::class)
        );
    }

    private function description(): array
    {
        $values = [
            ['id' => '11', 'amount' => 3.0, 'qty' => 2, 'editable' => true],
            ['id' => '12', 'amount' => 5.0, 'qty' => 1, 'editable' => false],
            ['id' => '13', 'amount' => 7.0, 'qty' => 1, 'editable' => true]
        ];
        return [
            'base' => 10.0,
            'fields' => [
                ['id' => '1', 'type' => 'select', 'required' => true, 'values' => $values],
                ['id' => '2', 'type' => 'radio', 'required' => false, 'values' => $values],
                ['id' => '3', 'type' => 'checkbox', 'required' => false, 'values' => $values],
                ['id' => '4', 'type' => 'multi', 'required' => false, 'values' => $values]
            ]
        ];
    }

    public function testNativeSelectionsAndEditableQuantities(): void
    {
        $service = $this->service();
        $description = $this->description();
        $options = [1 => '11', 2 => '12', 3 => [11 => '11', 12 => '12'], 4 => ['13', '11']];
        $quantities = [1 => '4', 3 => [11 => '3'], 4 => [13 => '2', 11 => '1']];
        self::assertSame(58.0, $service->validate($description, $options, $quantities));
        $post = ['product' => '9', 'bundle_option' => $options, 'bundle_option_qty' => $quantities];
        $saved = $post;
        $saved['bundle_option'][1] = 11;
        $saved['bundle_option'][4] = [11, 13];
        self::assertTrue($service->matches($description, $post, $saved));
        $saved['bundle_option_qty'][1] = '5';
        self::assertFalse($service->matches($description, $post, $saved));
        $saved['bundle_option_qty'][1] = '4';
        $saved['bundle_option'][1] = 13;
        self::assertFalse($service->matches($description, $post, $saved));
    }

    public function testDefaultsAndDynamicBase(): void
    {
        $description = $this->description();
        $description['base'] = 0.0;
        self::assertSame(6.0, $this->service()->validate($description, [1 => '11'], []));
    }

    public static function invalidRequests(): array
    {
        return [
            'scalar options' => ['11', []],
            'scalar quantities' => [[1 => '11'], '3'],
            'no options' => [[], []],
            'missing required' => [[2 => '11'], []],
            'unknown option' => [[1 => '11', 9 => '12'], []],
            'wrong selection' => [[1 => '99'], []],
            'array for select' => [[1 => ['11']], []],
            'scalar for multi' => [[1 => '11', 4 => '13'], []],
            'invalid checkbox keys' => [[1 => '11', 3 => [1 => '11']], []],
            'duplicate multi' => [[1 => '11', 4 => ['11', '11']], []],
            'nonlist multi' => [[1 => '11', 4 => [5 => '11']], []],
            'quantity for unselected option' => [[1 => '11'], [2 => '2']],
            'unknown quantity' => [[1 => '11'], [9 => '2']],
            'quantity for fixed selection' => [[1 => '12'], [1 => '2']],
            'zero quantity' => [[1 => '11'], [1 => '0']],
            'negative quantity' => [[1 => '11'], [1 => '-1']],
            'decimal quantity' => [[1 => '11'], [1 => '1.5']],
            'too large quantity' => [[1 => '11'], [1 => '10001']],
            'array quantity for select' => [[1 => '11'], [1 => [11 => '2']]],
            'quantity for unknown selection' => [[1 => '11', 4 => ['11']], [4 => [13 => '2']]],
            'missing editable quantity' => [[1 => '11', 4 => ['11', '13']], [4 => [11 => '2']]],
            'nested quantity' => [[1 => '11', 4 => ['11']], [4 => [11 => ['2']]]],
            'null quantity' => [[1 => '11'], [1 => null]]
        ];
    }

    #[DataProvider('invalidRequests')]
    public function testInvalidRequestsAreRejected(mixed $options, mixed $quantities): void
    {
        $this->expectException(LocalizedException::class);
        $this->service()->validate($this->description(), $options, $quantities);
    }

    public static function priceTypes(): array
    {
        return [
            'fixed' => [1, 20.0],
            'dynamic' => [0, 0.0]
        ];
    }

    #[DataProvider('priceTypes')]
    public function testDescribeUsesNativeBundlePrices(int $priceType, float $base): void
    {
        $store = $this->createStub(Store::class);
        $store->method('getBaseCurrencyCode')->willReturn('USD');
        $store->method('getCurrentCurrencyCode')->willReturn('USD');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $tax = $this->createStub(Tax::class);
        $tax->method('displayPriceExcludingTax')->willReturn(true);
        $tier = $this->createStub(TierPrice::class);
        $tier->method('getTierPriceList')->willReturn([]);
        $amount = $this->createStub(AmountInterface::class);
        $amount->method('getValue')->willReturn(20.0);
        $final = $this->createStub(FinalPrice::class);
        $final->method('getPriceWithoutOption')->willReturn($amount);
        $info = $this->createStub(PriceInfoInterface::class);
        $info->method('getPrice')->willReturnCallback(
            static fn ($code) => $code === TierPrice::PRICE_CODE ? $tier : $final
        );

        $selection = $this->createStub(Product::class);
        $selection->method('getTypeId')->willReturn('simple');
        $selection->method('getPriceInfo')->willReturn($info);
        $selection->method('getOptions')->willReturn([]);
        $selection->method('isSalable')->willReturn(true);
        $selection->method('getName')->willReturn('Component');
        $selection->method('__call')->willReturnCallback(static fn ($method) => match ($method) {
            'getSelectionId' => '11',
            'getSelectionQty' => '2.0000',
            'getSelectionCanChangeQty' => 1,
            default => null
        });
        $option = $this->createStub(Option::class);
        $option->method('getOptionId')->willReturn(1);
        $option->method('getType')->willReturn('select');
        $option->method('getTitle')->willReturn('Component');
        $option->method('getRequired')->willReturn(true);
        $option->method('__call')->willReturnCallback(
            static fn ($method) => $method === 'getSelections' ? [$selection] : null
        );
        $options = $this->createStub(OptionsCollection::class);
        $options->method('appendSelections')->willReturn([$option]);
        $selections = $this->createStub(SelectionsCollection::class);
        $type = $this->createStub(Type::class);
        $type->method('getOptionsCollection')->willReturn($options);
        $type->method('getSelectionsCollection')->willReturn($selections);
        $type->method('getOptionsIds')->willReturn([1]);

        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('bundle');
        $product->method('getOptions')->willReturn([]);
        $product->method('getPriceInfo')->willReturn($info);
        $product->method('getTypeInstance')->willReturn($type);
        $product->method('__call')->willReturnCallback(
            static fn ($method) => $method === 'getPriceType' ? $priceType : null
        );
        $selectionPrice = $this->createStub(BundleSelectionPrice::class);
        $selectionPrice->method('getValue')->willReturn(3.5);
        $prices = $this->createMock(BundleSelectionFactory::class);
        $prices->expects(self::once())->method('create')->with($product, $selection, 1)
            ->willReturn($selectionPrice);

        $visibility = $this->createMock(UnitPrice::class);
        $visibility->expects(self::once())->method('mayDisplay')->with($selection)->willReturn(true);
        $description = (new BundleOptions($prices, $stores, $tax, $visibility))->describe($product);
        self::assertNotNull($description);
        self::assertSame($base, $description['base']);
        self::assertSame([
            'id' => '11', 'label' => 'Component', 'amount' => 3.5, 'qty' => 2, 'editable' => true
        ], $description['fields'][0]['values'][0]);
    }

    public function testUnsupportedProductUsesProductPage(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('simple');
        self::assertNull($this->service()->describe($product));
    }

    public function testMalformedSavedRequestCannotConfirm(): void
    {
        $post = ['bundle_option' => [1 => '11']];
        self::assertFalse($this->service()->matches($this->description(), $post, ['bundle_option' => [1 => ['11']]]));
    }
}
