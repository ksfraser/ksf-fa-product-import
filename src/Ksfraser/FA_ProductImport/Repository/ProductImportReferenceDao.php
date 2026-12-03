<?php
declare(strict_types=1);

namespace Ksfraser\FA_ProductImport\Repository;

/**
 * Read-only access to FA reference data (sales_types, currencies, stock_items).
 *
 * These are reference-data reads, not manipulation of FA data. No native FA
 * function exists for bulk listing these tables, so SQL is used here. All FA
 * table *writes* (e.g. prices commits) go through the NativeResponder
 * wrappers instead.
 *
 * @since 1.0.0
 * @BABOK Related: FR-PII-005
 */
class ProductImportReferenceDao
{
    private $prefix;

    public function __construct()
    {
        $this->prefix = defined('TB_PREF') ? (string)TB_PREF : '0_';
    }

    public function getSalesTypes(): array
    {
        $sql = "SELECT id, name FROM {$this->prefix}sales_types WHERE inactive = 0 ORDER BY name";
        $res = db_query($sql, 'Could not list sales types');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function getCurrencies(): array
    {
        $sql = "SELECT curr_abrev FROM {$this->prefix}currencies ORDER BY curr_abrev";
        $res = db_query($sql, 'Could not list currencies');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function getStockItems(int $limit = 500): array
    {
        $sql = "SELECT stock_id, description FROM {$this->prefix}stock_items ORDER BY stock_id LIMIT " . (int) $limit;
        $res = db_query($sql, 'Could not list stock items');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }
}
