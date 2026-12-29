<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Settings
{
    private const PLACEMENTS = [
        'catalog_category_view' => 'category',
        'catalogsearch_result_index' => 'search',
        'catalog_product_view' => 'product_lists',
        'cms_index_index' => 'widgets',
        'cms_page_view' => 'widgets'
    ];

    /**
     * @param ScopeConfigInterface $config
     */
    public function __construct(private readonly ScopeConfigInterface $config)
    {
    }

    /**
     * Allow direct preview reads only while a placement is active.
     *
     * @return bool
     */
    public function enabled(): bool
    {
        if (!$this->flag('enabled')) {
            return false;
        }
        foreach (array_unique(self::PLACEMENTS) as $placement) {
            if ($this->flag($placement)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check the action against the explicit placement list.
     *
     * @param string $action
     * @return bool
     */
    public function onPage(string $action): bool
    {
        return isset(self::PLACEMENTS[$action]) && $this->flag('enabled') && $this->flag(self::PLACEMENTS[$action]);
    }

    /**
     * Choose between a preview and a purchase form.
     *
     * @return bool
     */
    public function canAdd(): bool
    {
        return $this->enabled() && $this->flag('allow_add');
    }

    /**
     * Show native product review aggregates on opted-in store views.
     *
     * @return bool
     */
    public function reviews(): bool
    {
        return $this->flag('reviews');
    }

    /**
     * Read the product navigation preference.
     *
     * @return bool
     */
    public function navigation(): bool
    {
        return $this->flag('navigation');
    }

    /**
     * Enable the editable drawer only on stores that permit quick purchases.
     *
     * @return bool
     */
    public function drawer(): bool
    {
        foreach (array_keys(array_unique(self::PLACEMENTS)) as $action) {
            if ($this->afterAdd($action) === 'drawer') {
                return true;
            }
        }
        return false;
    }

    /**
     * Require both the drawer and the merchant's coupon switch.
     *
     * @return bool
     */
    public function coupons(): bool
    {
        return $this->drawer() && $this->flag('coupons');
    }

    /**
     * Offer accessories only when requested.
     *
     * @return bool
     */
    public function suggestions(): bool
    {
        return $this->drawer() && $this->flag('suggestions');
    }

    /**
     * Show a single-unit action only on enabled drawer recommendations.
     *
     * @return bool
     */
    public function quickAdd(): bool
    {
        return $this->flag('quick_add') && $this->suggestions();
    }

    /**
     * Respect both store switches normally enforced by the optional block and its cart layout.
     *
     * @return bool
     */
    public function automaticRecommendations(): bool
    {
        return $this->config->isSetFlag('kramkit_related/general/enabled', ScopeInterface::SCOPE_STORE)
            && $this->config->isSetFlag('kramkit_related/general/cart_enabled', ScopeInterface::SCOPE_STORE);
    }

    /**
     * Resolve presentation only for a placement that can accept purchases.
     *
     * @param string $action
     * @return string
     */
    public function afterAdd(string $action): string
    {
        if (!$this->onPage($action) || !$this->flag('allow_add')) {
            return '';
        }
        $placement = self::PLACEMENTS[$action];
        $mode = $this->config->getValue(
            'kramkit_ajaxcart/general/' . $placement . '_after_add',
            ScopeInterface::SCOPE_STORE
        );
        if (in_array($mode, ['drawer', 'inline', 'minicart'], true)) {
            return $mode;
        }
        return $this->flag('drawer') ? 'drawer' : ($this->flag('minicart') ? 'minicart' : 'inline');
    }

    /**
     * Mirror available product card actions only on opted-in stores.
     *
     * @return bool
     */
    public function shortcuts(): bool
    {
        return $this->flag('shortcuts');
    }

    /**
     * Require store permission before evaluating native checkout eligibility.
     *
     * @return bool
     */
    public function checkout(): bool
    {
        return $this->canAdd() && $this->flag('checkout');
    }

    /**
     * Select an allowlisted palette without injecting merchant CSS into the page.
     *
     * @return string
     */
    public function palette(): string
    {
        $color = $this->config->getValue('kramkit_ajaxcart/general/palette', ScopeInterface::SCOPE_STORE);
        return in_array($color, ['navy', 'graphite'], true) ? $color : 'forest';
    }

    /**
     * Keep a short merchant label in the current store's language.
     *
     * @return string
     */
    public function triggerLabel(): string
    {
        $label = trim((string)$this->config->getValue('kramkit_ajaxcart/general/label', ScopeInterface::SCOPE_STORE));
        return $label !== '' && mb_strlen($label) <= 48 ? $label : (string)__('Quick view');
    }

    /**
     * Use a dedicated card selector for each opt-in placement.
     *
     * @param string $action
     * @return string
     */
    public function placement(string $action): string
    {
        return self::PLACEMENTS[$action] ?? '';
    }

    /**
     * Honor the same store redirect as Magento's standard add action.
     *
     * @return bool
     */
    public function redirectToCart(): bool
    {
        return $this->config->isSetFlag('checkout/cart/redirect_to_cart', ScopeInterface::SCOPE_STORE);
    }

    /**
     * Allow local events only on opted-in stores.
     *
     * @return bool
     */
    public function events(): bool
    {
        return $this->enabled() && $this->flag('events');
    }

    /**
     * Resolve the current store view including inherited values.
     *
     * @param string $field
     * @return bool
     */
    private function flag(string $field): bool
    {
        return $this->config->isSetFlag('kramkit_ajaxcart/general/' . $field, ScopeInterface::SCOPE_STORE);
    }
}
