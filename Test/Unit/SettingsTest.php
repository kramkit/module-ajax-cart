<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Settings;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettingsTest extends TestCase
{
    public static function newPlacements(): array
    {
        return [
            ['widgets', 'cms_page_view'],
            ['widgets', 'cms_index_index'],
            ['product_lists', 'catalog_product_view']
        ];
    }

    #[DataProvider('newPlacements')]
    public function testOptInPlacementsCanOperateWithoutCategoryOrSearch(string $key, string $action): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(
            static fn ($path) => in_array(basename($path), [$key, 'enabled', 'allow_add', 'checkout'], true)
        );
        $config->method('getValue')->willReturnCallback(
            static fn ($path) => basename($path) === $key . '_after_add' ? 'drawer' : null
        );
        $settings = new Settings($config);
        self::assertTrue($settings->enabled());
        self::assertTrue($settings->drawer());
        self::assertTrue($settings->checkout());
        self::assertFalse($settings->shortcuts());
        self::assertSame($key, $settings->placement($action));
        self::assertSame('drawer', $settings->afterAdd($action));
        self::assertSame('', $settings->afterAdd('catalog_category_view'));
        self::assertSame('', $settings->afterAdd('checkout_cart_index'));
    }

    public function testRedirectUsesTheNativeStoreFlag(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::once())->method('isSetFlag')
            ->with('checkout/cart/redirect_to_cart', ScopeInterface::SCOPE_STORE)
            ->willReturn(true);
        self::assertTrue((new Settings($config))->redirectToCart());
    }

    public function testButtonPaletteAndLabelRespectTheStoreScope(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            ['kramkit_ajaxcart/general/palette', ScopeInterface::SCOPE_STORE, null, 'navy'],
            ['kramkit_ajaxcart/general/label', ScopeInterface::SCOPE_STORE, null, '  Découvrir  ']
        ]);
        $settings = new Settings($config);
        self::assertSame('navy', $settings->palette());
        self::assertSame('Découvrir', $settings->triggerLabel());
    }

    public function testUnsafePaletteAndOversizedLabelsFallBackToDefaults(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn(str_repeat('x', 49));
        $settings = new Settings($config);
        self::assertSame('forest', $settings->palette());
        self::assertSame('Quick view', $settings->triggerLabel());
    }

    public static function stores(): array
    {
        return [
            'disabled' => [['category', 'search', 'allow_add'], false, false, false],
            'no placements' => [['enabled', 'allow_add'], false, false, false],
            'category only' => [['enabled', 'category', 'allow_add'], true, false, true],
            'search only' => [['enabled', 'search', 'allow_add'], false, true, true],
            'read only' => [['enabled', 'category', 'search'], true, true, false]
        ];
    }

    #[DataProvider('stores')]
    public function testScopeAndPlacement(array $flags, bool $category, bool $search, bool $add): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(static function ($path, $scope) use ($flags) {
            self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
            self::assertStringStartsWith('kramkit_ajaxcart/general/', $path);
            return in_array(basename($path), $flags, true);
        });
        $settings = new Settings($config);
        self::assertSame($category, $settings->onPage('catalog_category_view'));
        self::assertSame($search, $settings->onPage('catalogsearch_result_index'));
        self::assertFalse($settings->onPage('checkout_cart_index'));
        self::assertSame($category || $search, $settings->enabled());
        self::assertSame($add, $settings->canAdd());
    }
}
