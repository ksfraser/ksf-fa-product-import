<?php
declare(strict_types=1);

namespace Ksfraser\FA_ProductImport\Repository;

/**
 * DAO for 0_ksf_product_import_matches.
 *
 * Only own-module tables are touched here.
 *
 * @since 1.0.0
 * @BABOK Related: FR-PII-003
 */
class ProductImportMatchDao
{
    private $table;
    private $stagingTable;
    private $sourceTable;

    public function __construct()
    {
        $this->table = TB_PREF . 'ksf_product_import_matches';
        $this->stagingTable = TB_PREF . 'ksf_product_import_staging';
        $this->sourceTable = TB_PREF . 'ksf_product_import_sources';
    }

    public function findByStagingAndStock(int $stagingId, string $stockId): ?array
    {
        $sql = "SELECT id FROM {$this->table}
            WHERE staging_id = " . (int) $stagingId . "
            AND stock_id = '" . mysqli_real_escape_string($GLOBALS['db'], $stockId) . "'
            LIMIT 1";
        $res = db_query($sql, 'Could not check existing match');
        if (!$res) {
            return null;
        }
        return db_fetch_assoc($res);
    }

    public function create(int $stagingId, string $stockId, string $matchType, string $matchedBy): bool
    {
        $sql = "INSERT INTO {$this->table}
            (staging_id, stock_id, match_type, matched_by, matched_at)
            VALUES (
                " . (int) $stagingId . ",
                '" . mysqli_real_escape_string($GLOBALS['db'], $stockId) . "',
                '" . mysqli_real_escape_string($GLOBALS['db'], $matchType) . "',
                '" . mysqli_real_escape_string($GLOBALS['db'], $matchedBy) . "',
                NOW()
            )";
        return (bool) db_query($sql, 'Could not create product match');
    }

    /**
     * Matched products joined to staging and source, for the price assignment UI.
     *
     * @return array
     */
    public function getMatchesForPricing(int $limit = 200): array
    {
        $sql = "SELECT m.id AS match_id, m.stock_id, m.match_type,
                s.name AS source_name, s.sku, s.retail_price, s.wholesale_price, s.currency,
                src.label AS source_label, src.role AS source_role
            FROM {$this->table} m
            JOIN {$this->stagingTable} s ON s.id = m.staging_id
            JOIN {$this->sourceTable} src ON src.id = s.source_id
            WHERE s.status = 'matched'
            ORDER BY m.matched_at DESC
            LIMIT " . (int) $limit;
        $res = db_query($sql, 'Could not list matched products for pricing');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function getAll(int $limit = 200): array
    {
        $sql = "SELECT pa.*, m.stock_id
            FROM {$this->table} m
            JOIN " . TB_PREF . "ksf_product_import_price_assignments pa ON pa.match_id = m.id
            ORDER BY pa.created_ts DESC LIMIT " . (int) $limit;
        $res = db_query($sql, 'Could not list price assignments');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }
}
