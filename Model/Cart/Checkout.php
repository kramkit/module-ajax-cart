<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use Magento\Checkout\Helper\Data as CheckoutHelper;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Quote\Model\Quote;
use Psr\Log\LoggerInterface;

class Checkout
{
    /**
     * @param CheckoutHelper $checkoutHelper
     * @param CustomerSession $customerSession
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CheckoutHelper $checkoutHelper,
        private readonly CustomerSession $customerSession,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Check whether Magento permits entering one-page checkout for this quote.
     *
     * @param Quote $quote
     * @return bool
     */
    public function allowed(Quote $quote): bool
    {
        try {
            return $quote->getId()
                && $quote->getIsActive()
                && $quote->hasItems()
                && !$quote->getHasError()
                && $quote->validateMinimumAmount()
                && $this->checkoutHelper->canOnepageCheckout()
                && ($this->customerSession->isLoggedIn() || $this->checkoutHelper->isAllowedGuestCheckout($quote));
        } catch (\Throwable $error) {
            $this->logger->warning('Unable to determine cart checkout availability.');
            return false;
        }
    }
}
