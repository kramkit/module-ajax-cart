<?php
declare(strict_types=1);

namespace KramKit\AjaxCart\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\Manager;
use Magento\Store\Model\ScopeInterface;

/** Reads only the native, public product review aggregate for the requested store. */
class ReviewSummary
{
    /**
     * @param ResourceConnection $resource
     * @param ScopeConfigInterface $config
     * @param Manager $modules
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly ScopeConfigInterface $config,
        private readonly Manager $modules
    ) {
    }

    /**
     * Return the published aggregate without exposing individual review records.
     *
     * @param int $productId
     * @param int $storeId
     * @return array{count: int, percent: int}|null
     */
    public function forProduct(int $productId, int $storeId): ?array
    {
        if ($productId <= 0 || $storeId <= 0) {
            return null;
        }

        try {
            if (!$this->modules->isEnabled('Magento_Review') || !$this->config->isSetFlag(
                'catalog/review/active',
                ScopeInterface::SCOPE_STORE,
                $storeId
            )) {
                return null;
            }

            $connection = $this->resource->getConnection();
            $summaryTable = $connection->quoteIdentifier($this->resource->getTableName('review_entity_summary'));
            $entityTable = $connection->quoteIdentifier($this->resource->getTableName('review_entity'));
            $row = $connection->fetchRow(
                "SELECT s.reviews_count, s.rating_summary FROM $summaryTable AS s "
                . "INNER JOIN $entityTable AS e ON e.entity_id = s.entity_type "
                . 'WHERE s.entity_pk_value = ? AND s.store_id = ? AND e.entity_code = ?',
                [$productId, $storeId, 'product']
            );
            if (!is_array($row) || !isset($row['reviews_count'], $row['rating_summary'])
                || !preg_match('/^[0-9]+$/D', (string)$row['reviews_count'])
                || !preg_match('/^[0-9]+$/D', (string)$row['rating_summary'])
            ) {
                return null;
            }
            $count = (int)$row['reviews_count'];
            $percent = (int)$row['rating_summary'];
            if ($percent > 100 || ($count === 0 && $percent !== 0)) {
                return null;
            }
            return ['count' => $count, 'percent' => $percent];
        } catch (\Throwable $exception) {
            return null;
        }
    }
}
