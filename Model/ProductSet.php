<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\Tax\Helper\Data as Tax;

class ProductSet
{
    /**
     * @param ProductRepositoryInterface $products
     * @param UnitPrice $prices
     * @param Quantity $quantities
     * @param ScopeConfigInterface $config
     * @param Session $customer
     * @param Tax $tax
     */
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly UnitPrice $prices,
        private readonly Quantity $quantities,
        private readonly ScopeConfigInterface $config,
        private readonly Session $customer,
        private readonly Tax $tax
    ) {
    }

    /**
     * Describe the same grouped members as Magento, omitting unavailable members.
     *
     * @param Product $product
     * @return array|null
     */
    public function members(Product $product): ?array
    {
        $children = $product->getTypeInstance()->getAssociatedProducts($product);
        if (count($children) > 12) {
            return null;
        }
        $rows = [];
        foreach ($children as $child) {
            if (!$child->isSalable()) {
                continue;
            }
            $item = $this->products->getById($child->getId(), false, $product->getStoreId());
            $sites = array_map('intval', $item->getWebsiteIds());
            if (!in_array($item->getTypeId(), ['simple', 'virtual'], true) || $item->getHasOptions()
                || !$this->prices->mayDisplay($item)
                || !in_array((int)$product->getStore()->getWebsiteId(), $sites, true)
            ) {
                return null;
            }
            $limits = $this->quantities->limits($item->getExtensionAttributes()?->getStockItem());
            if (!$limits || $this->prices->tiers($item)) {
                return null;
            }
            $rows[] = [
                'id' => (string)$item->getId(),
                'label' => (string)$item->getName(),
                'amount' => $this->prices->amount($item),
                'quantity' => $limits
            ];
        }
        return $rows ?: null;
    }

    /**
     * Require known members with independent whole-unit quantities.
     *
     * @param array $members
     * @param mixed $posted
     * @return array
     */
    public function ordered(array $members, mixed $posted): array
    {
        $known = array_column($members, null, 'id');
        if (!is_array($posted) || array_diff_key($posted, $known)) {
            throw new LocalizedException(__('Review the products in this group.'));
        }
        $quantities = [];
        foreach ($posted as $id => $qty) {
            if ($qty === '0' || $qty === '') {
                continue;
            }
            $rule = $known[$id]['quantity'];
            if (!is_string($qty) || !preg_match('/^[1-9][0-9]{0,8}$/D', $qty)
                || (int)$qty < $rule['min'] || (int)$qty > $rule['max'] || (int)$qty % $rule['step']
            ) {
                throw new LocalizedException(__('Check the quantity for %1.', $known[$id]['label']));
            }
            $quantities[$id] = (int)$qty;
        }
        if (!$quantities) {
            throw new LocalizedException(__('Choose at least one item in this group.'));
        }
        return $quantities;
    }

    /**
     * Expose labels and link prices only. Never return the actual download locations.
     *
     * @param Product $product
     * @return array|null
     */
    public function downloads(Product $product): ?array
    {
        $store = $product->getStore();
        if ((!$this->customer->isLoggedIn() && $this->config->isSetFlag(
            'catalog/downloadable/disable_guest_checkout',
            ScopeInterface::SCOPE_STORE
        )) || $store->getCurrentCurrencyCode() !== $store->getBaseCurrencyCode()
            || $this->tax->priceIncludesTax() || $this->tax->displayPriceIncludingTax()
        ) {
            return null;
        }
        $links = $product->getTypeInstance()->getLinks($product);
        if (!$links || count($links) > 32) {
            return null;
        }
        if (!$product->getLinksPurchasedSeparately()) {
            return [];
        }
        $values = [];
        foreach ($links as $link) {
            if ($link->getPrice() < 0) {
                return null;
            }
            $values[] = [
                'id' => (string)$link->getId(),
                'label' => (string)($link->getStoreTitle() ?: $link->getTitle()),
                'amount' => (float)$link->getPrice()
            ];
        }
        return $values;
    }

    /**
     * A separately sold link must be selected once and belong to this product.
     *
     * @param array $links
     * @param mixed $posted
     * @return float
     */
    public function linkAmount(array $links, mixed $posted): float
    {
        $prices = array_column($links, 'amount', 'id');
        if (!is_array($posted) || !$posted || !array_is_list($posted) || count($posted) > count($links)) {
            throw new LocalizedException(__('Choose a download.'));
        }
        $amount = 0.0;
        foreach ($posted as $id) {
            if (!is_string($id) || !isset($prices[$id])) {
                throw new LocalizedException(__('Check the selected downloads.'));
            }
            $amount += $prices[$id];
            unset($prices[$id]);
        }
        return $amount;
    }
}
