<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Helper\Product as Visibility;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Store\Model\StoreManagerInterface;

class PreviewData
{
    /**
     * @param ProductRepositoryInterface $products
     * @param StoreManagerInterface $stores
     * @param Visibility $visibility
     * @param StockConfigurationInterface $inventory
     * @param Image $images
     * @param Settings $settings
     * @param UnitPrice $prices
     * @param Choices $choices
     * @param Quantity $quantity
     * @param Summary $summary
     * @param CustomOptions $custom
     * @param ProductSet $sets
     * @param BundleOptions $bundles
     * @param ReviewSummary $reviews
     */
    public function __construct(
        private readonly ProductRepositoryInterface $products,
        private readonly StoreManagerInterface $stores,
        private readonly Visibility $visibility,
        private readonly StockConfigurationInterface $inventory,
        private readonly Image $images,
        private readonly Settings $settings,
        private readonly UnitPrice $prices,
        private readonly Choices $choices,
        private readonly Quantity $quantity,
        private readonly Summary $summary,
        private readonly CustomOptions $custom,
        private readonly ProductSet $sets,
        private readonly BundleOptions $bundles,
        private readonly ReviewSummary $reviews
    ) {
    }

    /**
     * Build a preview for an eligible product in the current website and store.
     *
     * @param int $id
     * @param bool $withDetails Skip media and descriptions during purchase validation.
     * @param bool $singleUnit Validate the price for one unit of an ordinary simple or virtual product.
     * @return array|null
     */
    public function get(int $id, bool $withDetails = true, bool $singleUnit = false): ?array
    {
        $store = $this->stores->getStore();
        $product = $this->products->getById($id, false, (int)$store->getId());
        if (!$product instanceof Product || !$this->visibility->canShow($product)
            || !in_array((int)$store->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true)
        ) {
            return null;
        }

        $salable = $product->isSalable();
        if (!$salable && !$this->inventory->isShowOutOfStock($store->getId())) {
            return null;
        }
        $data = [
            'id' => $id,
            'name' => (string)$product->getName(),
            'description' => $withDetails ? $this->summary->plain((string)$product->getShortDescription()) : '',
            'images' => $withDetails ? $this->gallery($product) : [],
            'price' => null,
            'purchase' => null
        ];
        if ($withDetails && $this->settings->reviews()) {
            $reviews = $this->reviews->forProduct($id, (int)$store->getId());
            if ($reviews && $reviews['count'] > 0) {
                $data['reviews'] = $reviews;
            }
        }
        $type = $product->getTypeId();
        $simple = in_array($type, ['simple', 'virtual'], true);
        if (!$this->prices->mayDisplay($product) || (!$simple && $product->getOptions())) {
            return $data;
        }
        $plain = $simple && !$product->getHasOptions() && !$product->getOptions();
        if ($plain) {
            $data['price'] = $this->prices->formatted($product);
        }
        if (!$salable || !$this->settings->canAdd()) {
            return $data;
        }
        $purchase = $this->purchase($product, $withDetails, !$withDetails && $plain && $singleUnit);
        if ($purchase !== null) {
            $data['purchase'] = $purchase;
            if (isset($purchase['amount']) && empty($purchase['members'])) {
                $data['price'] = $this->prices->format($purchase['amount']);
            }
        }
        return $data;
    }

    /**
     * Apply the same eligibility and price rules on preview and submission.
     *
     * @param Product $product
     * @param bool $withDetails
     * @param bool $skipTierPrices An ordinary item ordered at one unit uses the adjusted final price.
     * @return array|null
     */
    private function purchase(Product $product, bool $withDetails, bool $skipTierPrices): ?array
    {
        $type = $product->getTypeId();
        if ($type === 'grouped') {
            $members = $this->sets->members($product);
            return !$members ? null : [
                'quantity' => ['min' => 1, 'max' => 1, 'step' => 1],
                'choices' => [],
                'members' => $members
            ];
        }
        $quantity = $this->quantity->limits($product->getExtensionAttributes()?->getStockItem());
        if (!$quantity) {
            return null;
        }
        $data = ['quantity' => $quantity, 'choices' => []];
        if ($type === 'configurable') {
            $data['choices'] = $this->choices->forProduct($product, $withDetails, $quantity);
            return $data['choices'] ? $data : null;
        }
        if ($type === 'bundle') {
            $bundle = $this->bundles->describe($product);
            return $bundle ? $data + ['amount' => $bundle['base'], 'bundle' => $bundle] : null;
        }
        if (!in_array($type, ['simple', 'virtual', 'downloadable'], true)) {
            return null;
        }
        $tiers = $skipTierPrices ? [] : $this->prices->tiers($product);
        if ($type === 'downloadable') {
            $links = $this->sets->downloads($product);
            if ($links === null || $tiers) {
                return null;
            }
            $data['links'] = $links;
            if (!$withDetails && !$links) {
                $included = $product->getTypeInstance()->getLinks($product);
                $data['includedLinks'] = array_map('strval', array_keys($included));
            }
        } else {
            $fields = $this->custom->describe($product);
            if ($fields === null || ($fields && ($tiers || !$product->getHasOptions()))) {
                return null;
            }
            if ($fields) {
                $data['options'] = $fields;
            }
        }
        if ($tiers) {
            $data['tiers'] = $tiers;
        }
        if (!empty($data['options']) || array_key_exists('links', $data)) {
            $data['amount'] = $this->prices->amount($product);
        }
        return $data;
    }

    /**
     * Limit preview media to the main image and up to four extra images.
     *
     * @param Product $product
     * @return string[]
     */
    private function gallery(Product $product): array
    {
        $images = [$this->images->init($product, 'product_page_image_medium')->getUrl()];
        foreach ($product->getMediaGalleryImages() ?: [] as $item) {
            if ($item->getMediaType() !== 'image' || $item->getFile() === $product->getImage()) {
                continue;
            }
            $images[] = $this->images->init($product, 'product_page_image_medium')
                ->setImageFile($item->getFile())->getUrl();
            if (count($images) === 5) {
                break;
            }
        }
        return array_values(array_unique($images));
    }
}
