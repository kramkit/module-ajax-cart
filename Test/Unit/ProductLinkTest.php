<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Block\ProductLink;
use Magento\Catalog\Model\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductLinkTest extends TestCase
{
    public static function chooserValues(): array
    {
        return [
            ['product/14', 14],
            ['product/29/5', 29],
            ['product/0', 0],
            ['category/2', 0],
            ['product/9/1/2', 0],
            ['product/5x', 0],
            ['', 0]
        ];
    }

    #[DataProvider('chooserValues')]
    public function testOnlyProductLinksReceiveACacheIdentity(string $path, int $id): void
    {
        $block = $this->getMockBuilder(ProductLink::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getData'])
            ->getMock();
        $block->expects(self::atLeastOnce())->method('getData')->with('id_path')->willReturn($path);
        self::assertSame($id, $block->productId());
        self::assertSame($id ? [Product::CACHE_TAG . '_' . $id] : [], $block->getIdentities());
    }
}
