<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Observer\ConfirmAdd;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConfirmAddTest extends TestCase
{
    public function testNativeCompletionEventResolvesToTheObserver(): void
    {
        $events = new \DOMDocument();
        $events->load(dirname(__DIR__, 2) . '/etc/frontend/events.xml');
        $observer = (new \DOMXPath($events))->evaluate(
            'string(/config/event[@name="checkout_cart_add_product_complete"]/observer/@instance)'
        );
        self::assertSame(ConfirmAdd::class, $observer);
        self::assertTrue(class_exists($observer));
    }

    public static function attempts(): array
    {
        return [
            'dialog' => ['1', true, true, false, 27, true],
            'ordinary form' => [null, true, true, false, 27, false],
            'unmarked form' => ['0', true, true, false, 27, false],
            'browser navigation' => ['1', false, true, false, 27, false],
            'preview only' => ['1', true, false, false, 27, false],
            'quote error' => ['1', true, true, true, 27, false],
            'missing product' => ['1', true, true, false, 0, false]
        ];
    }

    #[DataProvider('attempts')]
    public function testAcknowledgement(
        ?string $marker,
        bool $ajax,
        bool $enabled,
        bool $error,
        int $id,
        bool $expected
    ): void {
        $request = $this->createStub(Request::class);
        $request->method('getPostValue')->willReturn($marker);
        $request->method('isAjax')->willReturn($ajax);
        $settings = $this->createStub(Settings::class);
        $settings->method('canAdd')->willReturn($enabled);
        $session = $this->createStub(Session::class);
        $session->method('getQuote')->willReturn(new DataObject(['has_error' => $error]));
        $response = $this->createMock(Response::class);
        $response->expects($expected ? self::once() : self::never())->method('setHeader')
            ->with('X-KramKit-Added', (string)$id, true);
        $event = new Event([
            'request' => $request,
            'response' => $response,
            'product' => new DataObject(['id' => $id])
        ]);
        (new ConfirmAdd($settings, $session))->execute(new Observer(['event' => $event]));
    }
}
