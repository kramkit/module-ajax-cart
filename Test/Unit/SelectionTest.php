<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Cart\Selection;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SelectionTest extends TestCase
{
    private function preview(): array
    {
        return [
            'price' => '$10.00',
            'purchase' => [
                'quantity' => ['min' => 2, 'max' => 12, 'step' => 2],
                'choices' => []
            ]
        ];
    }

    public function testSimpleAndConfigurablePrices(): void
    {
        $selection = new Selection();
        self::assertSame('$10.00', $selection->price($this->preview(), [], '2'));
        $preview = $this->preview();
        $preview['purchase']['choices'] = ['variants' => [
            ['selection' => [12 => '4', 13 => '7'], 'price' => '$15.00'],
            ['selection' => [12 => '5', 13 => '7'], 'price' => '$17.00']
        ]];
        self::assertSame('$15.00', $selection->price($preview, [13 => '7', 12 => '4'], '4'));
        self::assertSame('$17.00', $selection->price($preview, [12 => '5', 13 => '7'], '12'));
    }

    public function testTierPricesApplyOnlyToTheSelectedVariantAtItsBreak(): void
    {
        $selection = new Selection();
        $preview = $this->preview();
        $preview['purchase']['choices'] = ['variants' => [
            ['selection' => [12 => '4'], 'price' => '$15.00', 'tiers' => [
                ['qty' => 4, 'price' => '$12.00', 'amount' => 12],
                ['qty' => 8, 'price' => '$10.00', 'amount' => 10]
            ]],
            ['selection' => [12 => '5'], 'price' => '$17.00']
        ]];
        self::assertSame('$15.00', $selection->price($preview, [12 => '4'], '2'));
        self::assertSame('$12.00', $selection->price($preview, [12 => '4'], '4'));
        self::assertSame('$10.00', $selection->price($preview, [12 => '4'], '8'));
        self::assertSame('$17.00', $selection->price($preview, [12 => '5'], '8'));
    }

    public static function invalidSelections(): array
    {
        return [
            'integer quantity' => [false, [], 2],
            'zero quantity' => [false, [], '0'],
            'decimal quantity' => [false, [], '2.5'],
            'below minimum' => [false, [], '1'],
            'above maximum' => [false, [], '14'],
            'wrong increment' => [false, [], '3'],
            'simple scalar' => [false, '', '2'],
            'simple null' => [false, null, '2'],
            'simple unexpected options' => [false, [12 => '4'], '2'],
            'configurable scalar' => [true, '4', '2'],
            'configurable missing option' => [true, [12 => '4'], '2'],
            'configurable extra option' => [true, [12 => '4', 13 => '7', 14 => '8'], '2'],
            'configurable wrong value' => [true, [12 => '9', 13 => '7'], '2'],
            'configurable nested value' => [true, [12 => ['4'], 13 => '7'], '2'],
            'configurable integer value' => [true, [12 => 4, 13 => '7'], '2']
        ];
    }

    #[DataProvider('invalidSelections')]
    public function testInvalidSelections(bool $configurable, mixed $attributes, mixed $quantity): void
    {
        $preview = $this->preview();
        if ($configurable) {
            $preview['purchase']['choices'] = ['variants' => [
                ['selection' => [12 => '4', 13 => '7'], 'price' => '$15.00']
            ]];
        }
        $this->expectException(LocalizedException::class);
        (new Selection())->price($preview, $attributes, $quantity);
    }

    public function testUnavailableProductIsRejected(): void
    {
        $this->expectException(LocalizedException::class);
        (new Selection())->price([], [], '2');
    }

    public function testEffectiveRequestMustMatchPostAndContainOnlyAllowedFields(): void
    {
        $selection = new Selection();
        $post = ['product' => '12', 'qty' => '2', 'super_attribute' => [3 => '4'],
            'kk_quickview' => '1', 'form_key' => 'key'];
        self::assertTrue($selection->matchesRequest($post, array_reverse($post, true)));
        self::assertFalse($selection->matchesRequest($post, array_replace($post, ['product' => '13'])));
        self::assertFalse($selection->matchesRequest($post, array_replace($post, ['qty' => '4'])));
        self::assertFalse($selection->matchesRequest($post, array_replace($post, ['super_attribute' => [3 => '5']])));
        self::assertFalse($selection->matchesRequest($post, $post + ['related_product' => '99']));
        self::assertFalse($selection->matchesRequest($post + ['related_product' => '99'], $post));
        self::assertFalse($selection->matchesRequest(['product' => ['12']], ['product' => ['12']]));
        self::assertFalse($selection->matchesRequest(['product' => '0'], ['product' => '0']));
    }

    public function testSavedOptionsMustMatchEveryRequestedValue(): void
    {
        $selection = new Selection();
        self::assertTrue($selection->matchesOptions([], []));
        self::assertTrue($selection->matchesOptions([13 => '7', 12 => '4'], [12 => 4, 13 => 7]));
        self::assertFalse($selection->matchesOptions([12 => '4'], [12 => 5]));
        self::assertFalse($selection->matchesOptions([12 => '4'], [12 => 4, 13 => 7]));
    }
}
