<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\Summary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SummaryTest extends TestCase
{
    public static function samples(): array
    {
        return [
            ['<p>Café &amp; Tea</p><p>東京</p>', 'Café & Tea 東京'],
            ['<strong>1</strong><br />2&nbsp; 3', '1 2 3'],
            ['<style>.large{color:red}</style>Small<script>example()</script>', 'Small'],
            ['{{block class="Example"}}', ''],
            ['<div data-content-type="row">Nested layout</div>', ''],
            [str_repeat('茶', 280), str_repeat('茶', 280)],
            [str_repeat('茶', 281), str_repeat('茶', 279) . '…'],
            ['&lt;b&gt;Café&lt;/b&gt;', '<b>Café</b>']
        ];
    }

    #[DataProvider('samples')]
    public function testPlainText(string $source, string $expected): void
    {
        self::assertSame($expected, (new Summary())->plain($source));
    }
}
