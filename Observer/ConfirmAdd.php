<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Observer;

use KramKit\AjaxCart\Model\Settings;
use Magento\Checkout\Model\Session;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class ConfirmAdd implements ObserverInterface
{
    /**
     * @param Settings $settings
     * @param Session $session
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly Session $session
    ) {
    }

    /**
     * Confirm only completed dialog requests whose saved quote has no errors.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $request = $event->getRequest();
        if ($request->getPostValue('kk_quickview') !== '1' || !$request->isAjax() || !$this->settings->canAdd()) {
            return;
        }

        $productId = (int)$event->getProduct()->getId();
        if ($productId > 0 && !$this->session->getQuote()->getHasError()) {
            $event->getResponse()->setHeader('X-KramKit-Added', (string)$productId, true);
        }
    }
}
