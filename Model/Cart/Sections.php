<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use Magento\Checkout\Model\Cart;
use Magento\Checkout\Model\Session;
use Magento\Customer\CustomerData\SectionPoolInterface;
use Magento\Quote\Model\Quote;
use Psr\Log\LoggerInterface;

class Sections
{
    /**
     * @param Session $session
     * @param Cart $cart
     * @param SectionPoolInterface $sections
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Session $session,
        private readonly Cart $cart,
        private readonly SectionPoolInterface $sections,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Discard the in-memory quote after a rolled back edit before any theme reads it.
     *
     * @param Quote $quote
     * @return void
     */
    public function useQuote(Quote $quote): void
    {
        $this->session->replaceQuote($quote);
        $this->cart->setQuote($quote);
    }

    /**
     * Supply Magento's own private sections from the verified quote in the same response.
     *
     * @return array
     */
    public function load(): array
    {
        try {
            return $this->sections->getSectionsData(['cart', 'messages'], true);
        } catch (\Throwable $error) {
            $this->logger->warning('Cart sections require a storefront refresh.', ['exception' => $error]);
            return [];
        }
    }
}
