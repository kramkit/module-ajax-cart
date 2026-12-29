<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Test\Unit;

use KramKit\AjaxCart\Model\ReviewSummary;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Module\Manager;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReviewSummaryTest extends TestCase
{
    public static function rows(): array
    {
        return [
            'rated' => [['reviews_count' => '4', 'rating_summary' => '85'], ['count' => 4, 'percent' => 85]],
            'no votes' => [['reviews_count' => '2', 'rating_summary' => '0'], ['count' => 2, 'percent' => 0]],
            'missing' => [false, null],
            'invalid rating' => [['reviews_count' => '1', 'rating_summary' => '101'], null],
            'invalid count' => [['reviews_count' => '-1', 'rating_summary' => '50'], null],
            'inconsistent' => [['reviews_count' => '0', 'rating_summary' => '50'], null]
        ];
    }

    #[DataProvider('rows')]
    public function testReadsOnlyTheRequestedProductAndStore($row, ?array $expected): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('quoteIdentifier')->willReturnArgument(0);
        $connection->expects(self::once())->method('fetchRow')->with(
            self::callback(static fn ($sql) => str_contains($sql, 'e.entity_id = s.entity_type')),
            [42, 3, 'product']
        )->willReturn($row);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::once())->method('isSetFlag')
            ->with('catalog/review/active', ScopeInterface::SCOPE_STORE, 3)->willReturn(true);
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        self::assertSame($expected, (new ReviewSummary($resource, $config, $modules))->forProduct(42, 3));
    }

    public function testDisabledOrInvalidInputDoesNotQuery(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::never())->method('getConnection');
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(false);
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        $service = new ReviewSummary($resource, $config, $modules);
        self::assertNull($service->forProduct(0, 3));
        self::assertNull($service->forProduct(42, 0));
        self::assertNull($service->forProduct(42, 3));
    }

    public function testDisabledModuleAndUnavailableDatabaseFailGracefully(): void
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willThrowException(new \RuntimeException('Unavailable'));
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(true);
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnOnConsecutiveCalls(false, true);
        $service = new ReviewSummary($resource, $config, $modules);
        self::assertNull($service->forProduct(42, 3));
        self::assertNull($service->forProduct(42, 3));
    }
}
