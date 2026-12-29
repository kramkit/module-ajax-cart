<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Cart\Checkout;
use Magento\Checkout\Helper\Data as CheckoutHelper;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CheckoutTest extends TestCase
{
    public static function eligibility(): array
    {
        return [
            'signed in' => [1, true, true, false, true, true, true, false, true],
            'guest allowed' => [1, true, true, false, true, true, false, true, true],
            'guest blocked' => [1, true, true, false, true, true, false, false, false],
            'unsaved' => [null, true, true, false, true, true, true, true, false],
            'inactive' => [1, false, true, false, true, true, true, true, false],
            'empty' => [1, true, false, false, true, true, true, true, false],
            'quote error' => [1, true, true, true, true, true, true, true, false],
            'minimum unmet' => [1, true, true, false, false, true, true, true, false],
            'checkout disabled' => [1, true, true, false, true, false, true, true, false],
        ];
    }

    #[DataProvider('eligibility')]
    public function testEligibility(
        ?int $id,
        bool $active,
        bool $items,
        bool $error,
        bool $minimum,
        bool $enabled,
        bool $loggedIn,
        bool $guestAllowed,
        bool $expected
    ): void {
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn($id);
        $quote->method('getIsActive')->willReturn($active);
        $quote->method('hasItems')->willReturn($items);
        $quote->method('__call')->willReturnCallback(static function ($method) use ($error) {
            if ($method !== 'getHasError') {
                throw new \LogicException('Unexpected quote method.');
            }
            return $error;
        });
        $quote->method('validateMinimumAmount')->willReturn($minimum);
        $helper = $this->createStub(CheckoutHelper::class);
        $helper->method('canOnepageCheckout')->willReturn($enabled);
        $helper->method('isAllowedGuestCheckout')->willReturn($guestAllowed);
        $session = $this->createStub(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn($loggedIn);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        self::assertSame($expected, (new Checkout($helper, $session, $logger))->allowed($quote));
    }

    public function testPolicyFailureSuppressesCheckoutWithoutLoggingShopperData(): void
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getId')->willReturn(1);
        $quote->method('getIsActive')->willReturn(true);
        $quote->method('hasItems')->willReturn(true);
        $quote->method('__call')->willReturn(false);
        $quote->method('validateMinimumAmount')->willReturn(true);
        $helper = $this->createStub(CheckoutHelper::class);
        $helper->method('canOnepageCheckout')->willReturn(true);
        $helper->method('isAllowedGuestCheckout')->willThrowException(new \RuntimeException('Private data'));
        $session = $this->createStub(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn(false);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Unable to determine cart checkout availability.');

        self::assertFalse((new Checkout($helper, $session, $logger))->allowed($quote));
    }
}
