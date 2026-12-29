<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Quote\Model\Quote\Item;
use Magento\Swatches\Helper\Data as SwatchData;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Magento\Swatches\Model\Swatch;

class VariantMedia
{
    /**
     * @param Image $images
     * @param SwatchData $swatches
     * @param SwatchMedia $swatchImages
     */
    public function __construct(
        private readonly Image $images,
        private readonly SwatchData $swatches,
        private readonly SwatchMedia $swatchImages
    ) {
    }

    /**
     * Load visual option values together using Magento's store-aware swatch lookup.
     *
     * @param int[] $optionIds
     * @return array<int, array{color?: string, image?: string}>
     */
    public function swatches(array $optionIds): array
    {
        $result = [];
        foreach ($this->swatches->getSwatchesByOptionsId(array_unique($optionIds)) as $id => $swatch) {
            $type = (int)$swatch['type'];
            $value = (string)$swatch['value'];
            if ($type === Swatch::SWATCH_TYPE_VISUAL_COLOR
                && preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $value)
            ) {
                $result[$id] = ['color' => $value];
            } elseif ($type === Swatch::SWATCH_TYPE_VISUAL_IMAGE && $value !== '') {
                $url = $this->swatchImages->getSwatchAttributeImage(Swatch::SWATCH_IMAGE_NAME, $value);
                if ($url !== '') {
                    $result[$id] = ['image' => $url];
                }
            }
        }
        return $result;
    }

    /**
     * Return one child photo without loading its gallery.
     *
     * @param Product $product
     * @return string
     */
    public function previewImage(Product $product): string
    {
        return $this->childImage($product, 'product_page_image_medium', ['image', 'small_image', 'thumbnail']);
    }

    /**
     * Use the selected child's thumbnail or the store placeholder for configurable quote items.
     *
     * @param Item $line
     * @param string $native
     * @return string
     */
    public function cartImage(Item $line, string $native): string
    {
        if ($line->getProductType() !== Configurable::TYPE_CODE) {
            return $native;
        }
        $option = $line->getOptionByCode('simple_product');
        $child = $option?->getProduct();
        if ($child instanceof Product && (int)$child->getId() === (int)$option->getValue()) {
            $image = $this->childImage($child, 'mini_cart_product_thumbnail', ['thumbnail', 'small_image', 'image']);
            if ($image !== '') {
                return $image;
            }
        }
        return $this->images->getDefaultPlaceholderUrl('thumbnail');
    }

    /**
     * Try assigned image roles in order and disregard Magento's fallback for a missing file.
     *
     * @param Product $product
     * @param string $imageId
     * @param string[] $roles
     * @return string
     */
    private function childImage(Product $product, string $imageId, array $roles): string
    {
        $tried = [];
        foreach ($roles as $role) {
            $file = (string)$product->getData($role);
            if ($file === '' || $file === 'no_selection' || isset($tried[$file])) {
                continue;
            }
            $tried[$file] = true;
            $image = $this->images->init($product, $imageId)->setImageFile($file)->getUrl();
            if ($image !== '' && $image !== $this->images->getDefaultPlaceholderUrl()) {
                return $image;
            }
        }
        return '';
    }
}
