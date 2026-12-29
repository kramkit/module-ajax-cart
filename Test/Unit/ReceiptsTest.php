<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Cart\Receipts;
use Magento\Checkout\Model\Session;
use Magento\Framework\DataObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReceiptsTest extends TestCase
{
    private function session(DataObject $quote, array &$storage): Session
    {
        $session = $this->createStub(Session::class);
        $session->method('getQuote')->willReturn($quote);
        $session->method('getData')->willReturnCallback(
            static function ($key) use (&$storage) {
                return $storage[$key] ?? null;
            }
        );
        $session->method('__call')->willReturnCallback(
            static function ($method, $args) use (&$storage, $session) {
                if ($method !== 'setData') {
                    throw new \LogicException('Unexpected session method.');
                }
                $storage[$args[0]] = $args[1];
                return $session;
            }
        );
        return $session;
    }

    public static function changedOwnership(): array
    {
        return [
            'store changed' => ['store_id', 2],
            'customer changed' => ['customer_id', 8],
            'quote changed' => ['id', 18]
        ];
    }

    #[DataProvider('changedOwnership')]
    public function testReceiptsAreBoundToTheCurrentQuoteContext(string $field, int $value): void
    {
        $quote = new DataObject(['id' => 17, 'store_id' => 1, 'customer_id' => 7]);
        $storage = [];
        $receipts = new Receipts($this->session($quote, $storage));
        $receipts->remember('operation', ['state' => 'added', 'line' => 3]);
        self::assertSame(['state' => 'added', 'line' => 3], $receipts->recall('operation'));
        $quote->setData($field, $value);
        self::assertSame(['state' => 'unknown'], $receipts->recall('operation'));
    }

    public function testExpiredAndMissingReceiptsAreNotRecalled(): void
    {
        $quote = new DataObject(['id' => 17, 'store_id' => 1, 'customer_id' => 0]);
        $storage = [];
        $receipts = new Receipts($this->session($quote, $storage));
        self::assertNull($receipts->recall('missing'));
        $receipts->remember('operation', ['state' => 'unknown']);
        $storage['kramkit_quickview_receipts']['operation']['expires'] = time() - 1;
        self::assertNull($receipts->recall('operation'));
    }

    public function testHistoryIsBoundedAndRetainsTheMostRecentOperations(): void
    {
        $quote = new DataObject(['id' => 17, 'store_id' => 1, 'customer_id' => 0]);
        $storage = [];
        $receipts = new Receipts($this->session($quote, $storage));
        for ($i = 0; $i < 13; $i++) {
            $receipts->remember('operation' . $i, ['state' => 'updated', 'line' => $i]);
        }
        self::assertCount(12, $storage['kramkit_quickview_receipts']);
        self::assertNull($receipts->recall('operation0'));
        self::assertSame(['state' => 'updated', 'line' => 1], $receipts->recall('operation1'));
        self::assertSame(['state' => 'updated', 'line' => 12], $receipts->recall('operation12'));
    }
}
