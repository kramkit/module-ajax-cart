<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\CustomOptions;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Option;
use Magento\Catalog\Model\Product\Option\Value;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Pricing\PriceInfoInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as Tax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CustomOptionsTest extends TestCase
{
    private function service(): CustomOptions
    {
        return new CustomOptions(
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(Tax::class)
        );
    }

    private function fields(): array
    {
        return [
            ['id' => '1', 'type' => 'field', 'required' => true, 'max' => 5, 'amount' => 2.0, 'values' => []],
            ['id' => '2', 'type' => 'area', 'required' => false, 'max' => 10, 'amount' => 1.0, 'values' => []],
            ['id' => '3', 'type' => 'drop_down', 'required' => true, 'max' => 0, 'amount' => 0.0,
                'values' => [['id' => '11', 'amount' => 3.0], ['id' => '12', 'amount' => 4.0]]],
            ['id' => '4', 'type' => 'checkbox', 'required' => false, 'max' => 0, 'amount' => 0.0,
                'values' => [['id' => '21', 'amount' => 1.5], ['id' => '22', 'amount' => 2.5]]],
            ['id' => '5', 'type' => 'date', 'required' => false, 'max' => 0, 'amount' => 5.0, 'values' => []]
        ];
    }

    public function testValidateAndMatchNativeOptions(): void
    {
        $service = $this->service();
        $options = [
            1 => 'Hello', 2 => "A\r\nB", 3 => '12', 4 => ['22', '21'],
            5 => ['date' => '2028-02-29', 'date_internal' => '2028-02-29 00:00:00']
        ];
        self::assertSame(16.0, $service->validate($this->fields(), $options));
        $saved = $options;
        $saved[2] = "A\nB";
        $saved[4] = ['21', '22'];
        self::assertTrue($service->matches($this->fields(), $options, $saved));
        $saved[3] = '11';
        self::assertFalse($service->matches($this->fields(), $options, $saved));
        self::assertSame(6.0, $service->validate($this->fields(), [1 => 'Hello', 3 => '12', 4 => []]));
    }

    public static function invalidOptions(): array
    {
        return [
            'scalar' => ['bad'],
            'missing required' => [[3 => '12']],
            'unknown option' => [[1 => 'Hi', 3 => '12', 99 => 'x']],
            'long text' => [[1 => 'abcdef', 3 => '12']],
            'newline in field' => [[1 => "a\nb", 3 => '12']],
            'invalid UTF-8' => [[1 => "\xff", 3 => '12']],
            'nested text' => [[1 => ['Hi'], 3 => '12']],
            'invalid single' => [[1 => 'Hi', 3 => '99']],
            'array for single' => [[1 => 'Hi', 3 => ['12']]],
            'scalar multiple' => [[1 => 'Hi', 3 => '12', 4 => '21']],
            'duplicate multiple' => [[1 => 'Hi', 3 => '12', 4 => ['21', '21']]],
            'unknown multiple' => [[1 => 'Hi', 3 => '12', 4 => ['99']]],
            'invalid date' => [[1 => 'Hi', 3 => '12',
                5 => ['date' => '2027-02-29', 'date_internal' => '2027-02-29 00:00:00']]],
            'mismatched date' => [[1 => 'Hi', 3 => '12',
                5 => ['date' => '2028-02-29', 'date_internal' => '2028-03-01 00:00:00']]],
            'extra date field' => [[1 => 'Hi', 3 => '12',
                5 => ['date' => '2028-02-29', 'date_internal' => '2028-02-29 00:00:00', 'hour' => '1']]]
        ];
    }

    #[DataProvider('invalidOptions')]
    public function testInvalidOptionsAreRejected(mixed $options): void
    {
        $service = $this->service();
        self::assertFalse($service->matches($this->fields(), is_array($options) ? $options : [], []));
        $this->expectException(LocalizedException::class);
        $service->validate($this->fields(), $options);
    }

    public function testDescribeFallsBackForUnsupportedOptions(): void
    {
        $product = $this->createStub(Product::class);
        $option = $this->createStub(Option::class);
        $product->method('getTypeId')->willReturn('simple');
        $product->method('getOptions')->willReturn([$option]);
        $option->method('getType')->willReturn('file');
        $option->method('getId')->willReturn(1);
        self::assertNull($this->service()->describe($product));
    }

    public function testDescribeFixedAndPercentPricesInSafeStore(): void
    {
        $store = $this->createStub(Store::class);
        $store->method('getBaseCurrencyCode')->willReturn('USD');
        $store->method('getCurrentCurrencyCode')->willReturn('USD');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $tax = $this->createStub(Tax::class);
        $tax->method('priceIncludesTax')->willReturn(false);
        $tax->method('displayPriceExcludingTax')->willReturn(true);
        $price = $this->createStub(FinalPrice::class);
        $price->method('getValue')->willReturn(20.0);
        $priceInfo = $this->createStub(PriceInfoInterface::class);
        $priceInfo->method('getPrice')->willReturn($price);
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('virtual');
        $product->method('getPriceInfo')->willReturn($priceInfo);
        $text = $this->createStub(Option::class);
        $text->method('getId')->willReturn(1);
        $text->method('getType')->willReturn('field');
        $text->method('getTitle')->willReturn('Engraving');
        $text->method('getIsRequire')->willReturn(1);
        $text->method('getMaxCharacters')->willReturn(20);
        $text->method('getPrice')->willReturn(2);
        $text->method('getPriceType')->willReturn('fixed');
        $value = $this->createStub(Value::class);
        $value->method('getId')->willReturn(12);
        $value->method('getTitle')->willReturn('Premium');
        $value->method('getPrice')->willReturn(10);
        $value->method('getPriceType')->willReturn(Value::TYPE_PERCENT);
        $select = $this->createStub(Option::class);
        $select->method('getId')->willReturn(2);
        $select->method('getType')->willReturn('radio');
        $select->method('getTitle')->willReturn('Finish');
        $select->method('getValues')->willReturn([$value]);
        $product->method('getOptions')->willReturn([$text, $select]);
        $service = new CustomOptions($stores, $tax);
        $fields = $service->describe($product);
        self::assertNotNull($fields);
        self::assertSame(2.0, $fields[0]['amount']);
        self::assertSame(2.0, $fields[1]['values'][0]['amount']);
        self::assertSame(4.0, $service->validate($fields, [1 => 'Hi', 2 => '12']));
    }
}
