<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Cart\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfirmationTest extends TestCase
{
    public function testSuccessfulGroupReturnsPublicLineIdsAndOmitsInternalConfirmationData(): void
    {
        $result = (new Result())->reconcile($this->outcome(), $this->cart());

        self::assertSame([
            'state' => 'added',
            'redirect' => null,
            'line' => 31,
            'product' => 21,
            'qty' => 4.0,
            'lines' => [31, 32],
            'cart' => $this->publicCart()
        ], $result);
    }

    public static function lineMismatches(): array
    {
        return [
            'second line missing' => [null],
            'second quantity changed' => [['id' => 32, 'product' => 22, 'qty' => 2, 'variant' => 'fingerprint-22']],
            'second product changed' => [['id' => 32, 'product' => 23, 'qty' => 1, 'variant' => 'fingerprint-22']],
            'second configuration changed' => [['id' => 32, 'product' => 22, 'qty' => 1, 'variant' => 'wrong']],
            'second configuration missing' => [['id' => 32, 'product' => 22, 'qty' => 1]]
        ];
    }

    #[DataProvider('lineMismatches')]
    public function testAnyGroupMismatchRejectsTheEntireConfirmation(?array $mismatchedLine): void
    {
        $cart = $this->cart();
        $expected = $this->publicCart();
        if ($mismatchedLine === null) {
            array_shift($cart['items']);
            array_shift($expected['items']);
        } else {
            $cart['items'][0] = $mismatchedLine;
            unset($mismatchedLine['variant']);
            $expected['items'][0] = $mismatchedLine;
        }

        self::assertSame(
            ['state' => 'conflict', 'cart' => $expected],
            (new Result())->reconcile($this->outcome(), $cart)
        );
    }

    public static function couponOutcomes(): array
    {
        return [
            'applied' => ['applied', 'SAVE5', 'SAVE5', 'applied'],
            'cleared' => ['cleared', '', '', 'cleared'],
            'coupon changed' => ['applied', 'SAVE5', 'SAVE10', 'conflict'],
            'coupon removed after application' => ['applied', 'SAVE5', '', 'conflict'],
            'coupon remains after clear' => ['cleared', '', 'SAVE5', 'conflict'],
            'coupon snapshot field missing' => ['applied', 'SAVE5', null, 'conflict']
        ];
    }

    #[DataProvider('couponOutcomes')]
    public function testCouponConfirmationRequiresMatchingPersistedCode(
        string $state,
        string $requested,
        ?string $persisted,
        string $expected
    ): void {
        $cart = $this->cart();
        $public = $this->publicCart();
        if ($persisted !== null) {
            $cart['coupon'] = $public['coupon'] = $persisted;
        }
        $outcome = ['state' => $state, 'couponHash' => hash('sha256', $requested)];

        self::assertSame(['state' => $expected, 'cart' => $public], (new Result())->reconcile($outcome, $cart));
    }

    public function testEmptyConfirmationCannotSucceed(): void
    {
        $result = (new Result())->reconcile(['state' => 'added', 'confirmed' => []], $this->cart());
        self::assertSame('conflict', $result['state']);
    }

    private function outcome(): array
    {
        $first = ['line' => 31, 'product' => 21, 'qty' => 4.0, 'variant' => 'fingerprint-21'];
        $second = ['line' => 32, 'product' => 22, 'qty' => 1.0, 'variant' => 'fingerprint-22'];
        return ['state' => 'added', 'confirmed' => [$first, $second], 'redirect' => null] + $first;
    }

    private function cart(): array
    {
        return ['items' => [
            ['id' => 32, 'product' => 22, 'qty' => 1, 'variant' => 'fingerprint-22'],
            ['id' => 93, 'product' => 75, 'qty' => 1, 'variant' => 'unrelated-variant'],
            ['id' => 31, 'product' => 21, 'qty' => 4, 'variant' => 'fingerprint-21']
        ], 'version' => 'current'];
    }

    private function publicCart(): array
    {
        return ['items' => [
            ['id' => 32, 'product' => 22, 'qty' => 1],
            ['id' => 93, 'product' => 75, 'qty' => 1],
            ['id' => 31, 'product' => 21, 'qty' => 4]
        ], 'version' => 'current'];
    }
}
