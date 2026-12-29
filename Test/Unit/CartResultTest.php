<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Cart\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CartResultTest extends TestCase
{
    public static function mutations(): array
    {
        return [
            'added' => [
                'added', ['id' => 3, 'product' => 9, 'qty' => 2, 'variant' => 'red'], 'red', 'added'
            ],
            'updated' => [
                'updated', ['id' => 3, 'product' => 9, 'qty' => 2, 'variant' => 'red'], 'red', 'updated'
            ],
            'changed selection' => [
                'added', ['id' => 3, 'product' => 9, 'qty' => 2, 'variant' => 'blue'], 'red', 'conflict'
            ],
            'missing selection' => [
                'added', ['id' => 3, 'product' => 9, 'qty' => 2], 'red', 'conflict'
            ],
            'changed quantity' => [
                'updated', ['id' => 3, 'product' => 9, 'qty' => 3, 'variant' => 'red'], 'red', 'conflict'
            ],
            'changed product' => [
                'added', ['id' => 3, 'product' => 10, 'qty' => 2, 'variant' => 'red'], 'red', 'conflict'
            ],
            'missing line' => ['added', null, 'red', 'conflict'],
            'removed' => ['removed', null, 'red', 'removed'],
            'still present' => [
                'removed', ['id' => 3, 'product' => 9, 'qty' => 2, 'variant' => 'red'], 'red', 'conflict'
            ]
        ];
    }

    #[DataProvider('mutations')]
    public function testReconcile(string $state, ?array $line, string $variant, string $expected): void
    {
        $outcome = ['state' => $state, 'line' => 3, 'product' => 9, 'qty' => 2, 'variant' => $variant];
        $cart = ['items' => $line === null ? [] : [$line], 'version' => 'version'];
        $result = (new Result())->reconcile($outcome, $cart);
        self::assertSame($expected, $result['state']);
        $publicCart = $cart;
        foreach (array_keys($publicCart['items']) as $key) {
            unset($publicCart['items'][$key]['variant']);
        }
        self::assertSame($publicCart, $result['cart']);
        self::assertArrayNotHasKey('variant', $result);
    }

    public function testVariantReplacementRequiresTheOldLineToBeGone(): void
    {
        $current = ['id' => 8, 'product' => 4, 'qty' => 2, 'variant' => 'blue'];
        $prior = ['id' => 5, 'variant' => 'red'] + $current;
        $receipt = ['state' => 'updated', 'line' => 8, 'previous' => 5] + $current;
        $result = new Result();
        self::assertSame('conflict', $result->reconcile($receipt, ['items' => [$current, $prior]])['state']);
        $saved = $result->reconcile($receipt, ['items' => [$current]]);
        self::assertSame('updated', $saved['state']);
        self::assertArrayNotHasKey('previous', $saved);
        $receipt['previous'] = 8;
        self::assertSame('updated', $result->reconcile($receipt, ['items' => [$current]])['state']);
    }

    public function testGroupReceiptRequiresEverySavedLine(): void
    {
        $first = ['product' => 3, 'qty' => 1, 'variant' => 'plain'];
        $second = ['product' => 8] + $first;
        $receipt = ['state' => 'added', 'confirmed' => [['line' => 4] + $first, ['line' => 9] + $second]];
        $result = new Result();
        $cart = ['items' => [['id' => 4] + $first]];
        self::assertSame('conflict', $result->reconcile($receipt, $cart)['state']);
        $cart['items'][] = ['id' => 9] + $second;
        self::assertSame([4, 9], $result->reconcile($receipt, $cart)['lines']);
    }

    public function testUnconfirmedOutcomeDoesNotBecomeSuccess(): void
    {
        $result = (new Result())->reconcile(['state' => 'unknown'], ['items' => []]);
        self::assertSame('unknown', $result['state']);
    }
}
