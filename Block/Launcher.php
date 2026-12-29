<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Block;

use KramKit\AjaxCart\Model\Settings;
use Magento\Framework\View\Element\Template;

class Launcher extends Template
{
    /**
     * @param Template\Context $context
     * @param Settings $settings
     * @param array $data
     */
    public function __construct(
        Template\Context $context,
        private readonly Settings $settings,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Check the placement against the current store view.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->settings->onPage($this->getRequest()->getFullActionName());
    }

    /**
     * Allow movement between products in the same result set.
     *
     * @return bool
     */
    public function hasNavigation(): bool
    {
        return $this->settings->navigation();
    }

    /**
     * Resolve the currency code for option price adjustments.
     *
     * @return string
     */
    public function currency(): string
    {
        return $this->_storeManager->getStore()->getCurrentCurrencyCode();
    }

    /**
     * Expose store-scoped presentation preferences.
     *
     * @return Settings
     */
    public function options(): Settings
    {
        return $this->settings;
    }

    /**
     * Limit dynamic controls to the enabled area of the current page.
     *
     * @return string
     */
    public function placement(): string
    {
        return $this->settings->placement($this->getRequest()->getFullActionName());
    }

    /**
     * Offer the cart drawer on enabled listings.
     *
     * @return bool
     */
    public function hasDrawer(): bool
    {
        return $this->settings->afterAdd($this->getRequest()->getFullActionName()) === 'drawer';
    }

    /**
     * Open the theme minicart for this placement.
     *
     * @return bool
     */
    public function minicart(): bool
    {
        return $this->settings->afterAdd($this->getRequest()->getFullActionName()) === 'minicart';
    }
}
