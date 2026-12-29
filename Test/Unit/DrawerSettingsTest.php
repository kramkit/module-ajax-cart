<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Settings;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DrawerSettingsTest extends TestCase
{
    public function testOverridesControlOnlyActivePlacements(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(
            static fn ($path) => in_array(basename($path), ['enabled', 'allow_add', 'category', 'search'], true)
        );
        $config->method('getValue')->willReturnCallback(static function ($path, $scope) {
            self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
            return basename($path) === 'category_after_add' ? 'minicart' : 'drawer';
        });
        $settings = new Settings($config);
        self::assertSame('minicart', $settings->afterAdd('catalog_category_view'));
        self::assertSame('drawer', $settings->afterAdd('catalogsearch_result_index'));
        self::assertSame('', $settings->afterAdd('checkout_cart_index'));
        self::assertTrue($settings->drawer());
    }

    public function testAutomaticRecommendationsRequireBothStoreSwitches(): void
    {
        foreach ([[false, false], [false, true], [true, false], [true, true]] as [$enabled, $cart]) {
            $config = $this->createStub(ScopeConfigInterface::class);
            $config->method('isSetFlag')->willReturnMap([
                ['kramkit_related/general/enabled', ScopeInterface::SCOPE_STORE, null, $enabled],
                ['kramkit_related/general/cart_enabled', ScopeInterface::SCOPE_STORE, null, $cart]
            ]);
            self::assertSame($enabled && $cart, (new Settings($config))->automaticRecommendations());
        }
    }

    public static function stores(): array
    {
        return [
            'enabled' => [['enabled', 'category', 'allow_add', 'drawer'], true],
            'search placement' => [['enabled', 'search', 'allow_add', 'drawer'], true],
            'drawer off' => [['enabled', 'category', 'allow_add'], false],
            'purchases off' => [['enabled', 'category', 'drawer'], false],
            'no placements' => [['enabled', 'allow_add', 'drawer'], false],
            'module off' => [['category', 'allow_add', 'drawer'], false]
        ];
    }

    #[DataProvider('stores')]
    public function testDrawerRequiresAnActivePlacementAndPurchases(array $flags, bool $expected): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(static function ($path, $scope) use ($flags) {
            self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
            self::assertStringStartsWith('kramkit_ajaxcart/general/', $path);
            return in_array(basename($path), $flags, true);
        });
        self::assertSame($expected, (new Settings($config))->drawer());
    }
}
