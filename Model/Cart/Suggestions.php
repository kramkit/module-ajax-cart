<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model\Cart;

use KramKit\AjaxCart\Model\Settings;
use KramKit\AjaxCart\Model\UnitPrice;
use Magento\Catalog\Helper\Product as Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Checkout\Block\Cart\Crosssell;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;
use Psr\Log\LoggerInterface;

class Suggestions
{
    private const MODULE = 'KramKit_AutomaticRelatedProducts';
    private const BLOCK = \KramKit\AutomaticRelatedProducts\Block\CartRecommendations::class;

    /**
     * @param Settings $settings
     * @param Manager $modules
     * @param LayoutInterface $layout
     * @param CollectionFactory $collections
     * @param Visibility $visibility
     * @param UnitPrice $prices
     * @param QuickOffer $offers
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly Manager $modules,
        private readonly LayoutInterface $layout,
        private readonly CollectionFactory $collections,
        private readonly Visibility $visibility,
        private readonly UnitPrice $prices,
        private readonly QuickOffer $offers,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Follow the optional module's eligibility policy when installed, otherwise use native cross-sells.
     *
     * @param Quote $quote
     * @return array
     */
    public function choices(Quote $quote): array
    {
        if (!$this->settings->suggestions() || !$quote->getItemsCount()) {
            return [];
        }
        try {
            $automatic = $this->modules->isEnabled(self::MODULE) && $this->settings->automaticRecommendations()
                && class_exists(self::BLOCK);
            $block = $this->layout->createBlock($automatic ? self::BLOCK : Crosssell::class);
            $products = $automatic ? $block->items() : $block->getItems();
            if (!$products) {
                return [];
            }
            // Native cross-sells can filter by visibility without loading the attribute on each product.
            $ids = array_map(static fn ($item) => (int)$item->getId(), array_slice($products, 0, 12));
            $quickAdd = $this->settings->quickAdd();
            $collection = $this->collections->create()
                ->addStoreFilter($quote->getStoreId())
                ->addIdFilter($ids)
                ->addAttributeToSelect([
                    'name', 'status', 'visibility', 'url_key', 'price', 'msrp', 'msrp_display_actual_price_type'
                ])
                ->addUrlRewrite();
            if ($quickAdd) {
                $collection->addPriceData($quote->getCustomerGroupId(), $quote->getStore()->getWebsiteId())
                    ->addAttributeToSelect(['special_price', 'special_from_date', 'special_to_date', 'tax_class_id']);
            }
            $available = $collection->getItems();
            $links = [];
            $candidates = [];
            foreach (array_unique($ids) as $id) {
                $product = $available[$id] ?? null;
                if (!$product || !$this->visibility->canShow($product) || !$product->isSalable()
                    || !$this->prices->mayDisplay($product)
                ) {
                    continue;
                }
                $links[] = [
                    'id' => $id,
                    'name' => (string)$product->getName(),
                    'url' => $product->getProductUrl()
                ];
                $candidates[] = $product;
                if (count($links) === 3) {
                    break;
                }
            }
            if ($quickAdd) {
                $prices = $this->offers->pricesForOne($candidates);
                foreach ($links as $key => $link) {
                    if (isset($prices[$link['id']])) {
                        $links[$key] += $prices[$link['id']];
                    }
                }
            }
            return $links;
        } catch (\Throwable $error) {
            $this->logger->warning('Cart recommendations are unavailable.', ['exception' => $error]);
            return [];
        }
    }
}
