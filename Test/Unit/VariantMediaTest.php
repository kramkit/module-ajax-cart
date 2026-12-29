<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\VariantMedia;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\Option;
use Magento\Swatches\Helper\Data as SwatchData;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Magento\Swatches\Model\Swatch;
use PHPUnit\Framework\TestCase;

class VariantMediaTest extends TestCase
{
    public function testSwatchesExposeOnlyValidVisualValues(): void
    {
        $swatches = $this->createMock(SwatchData::class);
        $swatches->expects(self::once())->method('getSwatchesByOptionsId')->with([10, 11, 12, 13, 14, 15])
            ->willReturn([
                10 => ['type' => '1', 'value' => '#224488'],
                11 => ['type' => '2', 'value' => '/b/l/blue.png'],
                12 => ['type' => '0', 'value' => 'Błękit'],
                13 => ['type' => '3', 'value' => null],
                14 => ['type' => '1', 'value' => 'url(blue.png)'],
                15 => ['type' => '2', 'value' => '/m/i/missing.png']
            ]);
        $images = $this->createStub(SwatchMedia::class);
        $images->method('getSwatchAttributeImage')->willReturnMap([
            [Swatch::SWATCH_IMAGE_NAME, '/b/l/blue.png', 'https://store.example/media/blue.png'],
            [Swatch::SWATCH_IMAGE_NAME, '/m/i/missing.png', '']
        ]);
        $media = new VariantMedia($this->createStub(Image::class), $swatches, $images);

        self::assertSame([
            10 => ['color' => '#224488'],
            11 => ['image' => 'https://store.example/media/blue.png']
        ], $media->swatches([10, 11, 12, 13, 14, 15, 11]));
    }

    public function testPreviewUsesAlternateChildImageWhenBaseFileIsMissing(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnMap([
            ['image', null, '/m/i/missing.jpg'],
            ['small_image', null, '/b/l/blue.jpg']
        ]);
        $images = $this->createMock(Image::class);
        $images->expects(self::exactly(2))->method('init')->with($product, 'product_page_image_medium')
            ->willReturnSelf();
        $images->method('setImageFile')->willReturnSelf();
        $images->method('getUrl')->willReturnOnConsecutiveCalls('/placeholder.jpg', '/media/blue.jpg');
        $images->method('getDefaultPlaceholderUrl')->willReturn('/placeholder.jpg');

        self::assertSame('/media/blue.jpg', $this->media($images)->previewImage($product));
    }

    public function testConfigurableCartUsesActualChildImage(): void
    {
        $child = $this->createStub(Product::class);
        $child->method('getId')->willReturn(42);
        $child->method('getData')->willReturnMap([['thumbnail', null, '/g/r/green.jpg']]);
        $images = $this->createMock(Image::class);
        $images->expects(self::once())->method('init')->with($child, 'mini_cart_product_thumbnail')->willReturnSelf();
        $images->expects(self::once())->method('setImageFile')->with('/g/r/green.jpg')->willReturnSelf();
        $images->method('getUrl')->willReturn('/media/green.jpg');
        $images->method('getDefaultPlaceholderUrl')->willReturn('/placeholder.jpg');

        self::assertSame('/media/green.jpg', $this->media($images)->cartImage($this->line($child), '/media/red.jpg'));
    }

    public function testMissingChildImageUsesNeutralCartFallbackAndEmptyPreview(): void
    {
        $child = $this->createStub(Product::class);
        $child->method('getId')->willReturn(42);
        $child->method('getData')->willReturn('no_selection');
        $images = $this->createMock(Image::class);
        $images->expects(self::never())->method('init');
        $images->expects(self::once())->method('getDefaultPlaceholderUrl')->with('thumbnail')
            ->willReturn('/placeholder.jpg');
        $media = $this->media($images);

        self::assertSame('', $media->previewImage($child));
        self::assertSame('/placeholder.jpg', $media->cartImage($this->line($child), '/media/red.jpg'));
    }

    public function testSimpleCartPreservesMagentoImage(): void
    {
        $line = $this->createMock(Item::class);
        $line->method('getProductType')->willReturn('simple');
        $line->expects(self::never())->method('getOptionByCode');

        self::assertSame('/media/native.jpg', $this->media($this->createStub(Image::class))
            ->cartImage($line, '/media/native.jpg'));
    }

    private function line(Product $product): Item
    {
        $option = $this->createStub(Option::class);
        $option->method('getValue')->willReturn('42');
        $option->method('getProduct')->willReturn($product);
        $line = $this->createMock(Item::class);
        $line->method('getProductType')->willReturn('configurable');
        $line->expects(self::once())->method('getOptionByCode')->with('simple_product')->willReturn($option);
        return $line;
    }

    private function media(Image $images): VariantMedia
    {
        return new VariantMedia($images, $this->createStub(SwatchData::class), $this->createStub(SwatchMedia::class));
    }
}
