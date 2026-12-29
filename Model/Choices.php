<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\ConfigurableProduct\Helper\Data;
use Magento\ConfigurableProduct\Model\ConfigurableAttributeData;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Swatches\Model\SwatchAttributeType;

class Choices
{
    private const VARIANT_LIMIT = 64;

    /**
     * @param CatalogConfig $catalog
     * @param Data $options
     * @param ConfigurableAttributeData $attributes
     * @param UnitPrice $prices
     * @param VariantQuantity $quantity
     * @param VariantMedia $media
     * @param SwatchAttributeType $swatchType
     */
    public function __construct(
        private readonly CatalogConfig $catalog,
        private readonly Data $options,
        private readonly ConfigurableAttributeData $attributes,
        private readonly UnitPrice $prices,
        private readonly VariantQuantity $quantity,
        private readonly VariantMedia $media,
        private readonly SwatchAttributeType $swatchType
    ) {
    }

    /**
     * Build salable combinations for small matrices without exposing child identifiers.
     *
     * @param Product $parent
     * @param bool $withMedia
     * @param array|null $parentLimits Omit quantity rules already supplied for the parent.
     * @return array|null
     */
    public function forProduct(Product $parent, bool $withMedia = true, ?array $parentLimits = null): ?array
    {
        $type = $parent->getTypeInstance();
        if (!$type instanceof Configurable) {
            return null;
        }
        $ids = $type->getChildrenIds($parent->getId())[0] ?? [];
        if (!$ids || count($ids) > self::VARIANT_LIMIT) {
            return null;
        }
        $attributes = array_merge(
            $this->catalog->getProductAttributes(),
            ['price', 'status', 'msrp', 'msrp_display_actual_price_type', 'visibility']
        );
        $visual = [];
        foreach ($type->getConfigurableAttributes($parent) as $attribute) {
            $productAttribute = $attribute->getProductAttribute();
            $attributes[] = $productAttribute->getAttributeCode();
            if ($withMedia && $this->swatchType->isVisualSwatch($productAttribute)) {
                $visual[$attribute->getAttributeId()] = true;
            }
        }
        if ($withMedia) {
            $attributes = array_merge($attributes, ['image', 'small_image', 'thumbnail']);
        }
        // Magento adds the current website's stock status to the storefront collection in one join.
        $collection = $type->getUsedProductCollection($parent)
            ->addStoreFilter($parent->getStoreId())
            ->addAttributeToSelect(array_unique($attributes))
            ->addFilterByRequiredOptions()
            ->addTierPriceData();
        $children = [];
        foreach ($collection as $child) {
            if ((int)$child->getStatus() !== Status::STATUS_ENABLED || !$child->isSalable()) {
                continue;
            }
            if ($child->getHasOptions() || !in_array($child->getTypeId(), ['simple', 'virtual'], true)
                || !$this->prices->mayDisplay($child)
            ) {
                return null;
            }
            $children[(int)$child->getId()] = $child;
        }

        if (!$children || count($children) > self::VARIANT_LIMIT) {
            return null;
        }
        $limits = $this->quantity->forChildren($parent, array_keys($children));
        if (array_diff_key($children, $limits)) {
            return null;
        }
        $options = $this->options->getOptions($parent, $children);
        $data = $this->attributes->getAttributesData($parent, $options);
        $fields = [];
        $visualOptions = [];
        foreach ($data['attributes'] as $attribute) {
            $values = [];
            foreach ($attribute['options'] as $option) {
                if ($option['products']) {
                    $values[] = ['id' => (string)$option['id'], 'label' => (string)$option['label']];
                    if (isset($visual[$attribute['id']])) {
                        $visualOptions[] = (int)$option['id'];
                    }
                }
            }
            if (!$values) {
                return null;
            }
            $fields[] = [
                'id' => (string)$attribute['id'],
                'label' => (string)$attribute['label'],
                'values' => $values
            ];
        }
        if (!$fields) {
            return null;
        }

        if ($visualOptions) {
            $swatches = $this->media->swatches($visualOptions);
            foreach ($fields as &$field) {
                foreach ($field['values'] as &$value) {
                    $value += $swatches[$value['id']] ?? [];
                }
                unset($value);
            }
            unset($field);
        }

        $variants = [];
        $combinations = [];
        foreach ($children as $id => $child) {
            $selection = [];
            foreach ($fields as $field) {
                $value = $options['index'][$id][$field['id']] ?? null;
                if (!$value) {
                    return null;
                }
                $selection[$field['id']] = (string)$value;
            }
            $key = implode(':', $selection);
            if (isset($combinations[$key])) {
                return null;
            }
            $combinations[$key] = true;
            $variant = [
                'selection' => $selection,
                'price' => $this->prices->formatted($child)
            ];
            if ($limits[$id] !== $parentLimits) {
                $variant['quantity'] = $limits[$id];
            }
            $variant['image'] = $withMedia ? $this->media->previewImage($child) : '';
            if ($child->getData('tier_price')) {
                $tiers = $this->prices->tiers($child);
                if ($tiers) {
                    $variant['tiers'] = $tiers;
                }
            }
            $variants[] = $variant;
        }
        return ['fields' => $fields, 'variants' => $variants];
    }
}
