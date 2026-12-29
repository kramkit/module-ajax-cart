<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use ArrayIterator;
use KramKit\AjaxCart\Model\Choices;
use KramKit\AjaxCart\Model\UnitPrice;
use KramKit\AjaxCart\Model\VariantMedia;
use KramKit\AjaxCart\Model\VariantQuantity;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute as CatalogAttribute;
use Magento\ConfigurableProduct\Helper\Data;
use Magento\ConfigurableProduct\Model\ConfigurableAttributeData;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable\Attribute;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable\Product\Collection;
use Magento\Swatches\Model\SwatchAttributeType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VariantChoicesTest extends TestCase
{
    public static function mediaModes(): array
    {
        return [
            'preview with stricter variant' => [true, false],
            'purchase with stricter variant' => [false, false],
            'preview with inherited limits' => [true, true],
            'purchase with inherited limits' => [false, true]
        ];
    }

    #[DataProvider('mediaModes')]
    public function testVariantQuantitiesAndDisplayValues(bool $withMedia, bool $inherited): void
    {
        $type = $this->createStub(Configurable::class);
        $parent = $this->parent($type);
        $child = $this->child(20, true);
        $outOfStock = $this->child(21, false);
        $type->method('getChildrenIds')->willReturn([[20, 21]]);
        $catalogAttribute = $this->createStub(CatalogAttribute::class);
        $catalogAttribute->method('getAttributeCode')->willReturn('color');
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getAttributeId')->willReturn(50);
        $attribute->method('__call')->willReturnMap([['getProductAttribute', [], $catalogAttribute]]);
        $type->method('getConfigurableAttributes')->willReturn([$attribute]);

        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('addStoreFilter')->with(3)->willReturnSelf();
        $collection->expects(self::once())->method('addAttributeToSelect')->with(self::callback(
            fn (array $selected): bool => in_array('image', $selected, true) === $withMedia && !array_diff(
                ['name', 'price', 'msrp', 'msrp_display_actual_price_type', 'status', 'color'],
                $selected
            )
        ))->willReturnSelf();
        $collection->method('addFilterByRequiredOptions')->willReturnSelf();
        $collection->method('addTierPriceData')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new ArrayIterator([$child, $outOfStock]));
        $type->method('getUsedProductCollection')->willReturn($collection);

        $prices = $this->createMock(UnitPrice::class);
        $prices->expects(self::once())->method('mayDisplay')->with($child)->willReturn(true);
        $prices->expects(self::once())->method('formatted')->with($child)->willReturn('$25.00');
        $limits = ['min' => 4, 'max' => 20, 'step' => 4];
        $quantities = $this->createMock(VariantQuantity::class);
        $quantities->expects(self::once())->method('forChildren')->with($parent, [20])->willReturn([20 => $limits]);
        $optionsData = ['index' => [20 => [50 => 60]]];
        $options = $this->createMock(Data::class);
        $options->expects(self::once())->method('getOptions')->with($parent, [20 => $child])->willReturn($optionsData);
        $attributes = $this->createMock(ConfigurableAttributeData::class);
        $attributes->expects(self::once())->method('getAttributesData')->with($parent, $optionsData)->willReturn([
            'attributes' => [
                ['id' => 50, 'label' => 'Couleur', 'options' => [
                    ['id' => 60, 'label' => 'Émeraude', 'products' => [20]],
                    ['id' => 61, 'label' => 'Saphir', 'products' => []]
                ]]
            ]
        ]);
        $swatchType = $this->createMock(SwatchAttributeType::class);
        $swatchType->expects($withMedia ? self::once() : self::never())->method('isVisualSwatch')->willReturn(true);
        $media = $this->createMock(VariantMedia::class);
        $media->expects($withMedia ? self::once() : self::never())->method('swatches')->with([60])
            ->willReturn([60 => ['color' => '#008844']]);
        $media->expects($withMedia ? self::once() : self::never())->method('previewImage')->with($child)
            ->willReturn('/media/green.jpg');
        $catalog = $this->createStub(CatalogConfig::class);
        $catalog->method('getProductAttributes')->willReturn(['name']);
        $choices = new Choices(
            $catalog,
            $options,
            $attributes,
            $prices,
            $quantities,
            $media,
            $swatchType
        );

        $value = ['id' => '60', 'label' => 'Émeraude'];
        if ($withMedia) {
            $value['color'] = '#008844';
        }
        $parentLimits = $inherited ? $limits : ['min' => 1, 'max' => 20, 'step' => 1];
        self::assertSame([
            'fields' => [['id' => '50', 'label' => 'Couleur', 'values' => [$value]]],
            'variants' => [[
                'selection' => [50 => '60'],
                'price' => '$25.00',
                ...($inherited ? [] : ['quantity' => $limits]),
                'image' => $withMedia ? '/media/green.jpg' : ''
            ]]
        ], $choices->forProduct($parent, $withMedia, $parentLimits));
    }

    public function testOversizedMatrixStopsBeforeLoadingVariants(): void
    {
        $type = $this->createMock(Configurable::class);
        $type->method('getChildrenIds')->willReturn([range(1, 65)]);
        $type->expects(self::never())->method('getUsedProductCollection');
        $choices = new Choices(
            $this->createStub(CatalogConfig::class),
            $this->createStub(Data::class),
            $this->createStub(ConfigurableAttributeData::class),
            $this->createStub(UnitPrice::class),
            $this->createStub(VariantQuantity::class),
            $this->createStub(VariantMedia::class),
            $this->createStub(SwatchAttributeType::class)
        );

        self::assertNull($choices->forProduct($this->parent($type)));
    }

    private function parent(Configurable $type): Product
    {
        $parent = $this->createStub(Product::class);
        $parent->method('getId')->willReturn(10);
        $parent->method('getStoreId')->willReturn(3);
        $parent->method('getTypeInstance')->willReturn($type);
        return $parent;
    }

    private function child(int $id, bool $salable): Product
    {
        $child = $this->createStub(Product::class);
        $child->method('getId')->willReturn($id);
        $child->method('getStatus')->willReturn(1);
        $child->method('getTypeId')->willReturn('simple');
        $child->method('isSalable')->willReturn($salable);
        return $child;
    }
}
