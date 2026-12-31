<?php
declare(strict_types=1);

namespace Ksfraser\FA_ProductImport\Repository;

/**
 * DAO for 0_ksf_product_import_staging.
 *
 * Only own-module tables are touched here.
 *
 * @since 1.0.0
 * @BABOK Related: FR-PII-002
 */
class ProductImportStagingDao
{
    private $table;

    public function __construct()
    {
        $this->table = TB_PREF . 'ksf_product_import_staging';
    }

    public function getById(int $id): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE id = " . (int) $id . " LIMIT 1";
        $res = db_query($sql, 'Could not get staged product');
        if (!$res) {
            return null;
        }
        return db_fetch_assoc($res);
    }

    public function getBySourceAndExternalId(int $sourceId, $sourceProductId, ?string $variantId = null): ?array
    {
        if ($variantId !== null && $variantId !== '') {
            $sql = "SELECT id, status FROM {$this->table}
                WHERE source_id = " . (int) $sourceId . "
                AND source_product_id = '" . mysqli_real_escape_string($GLOBALS['db'], $sourceProductId) . "'
                AND source_variant_id = '" . mysqli_real_escape_string($GLOBALS['db'], $variantId) . "'
                LIMIT 1";
        } else {
            $sql = "SELECT id, status FROM {$this->table}
                WHERE source_id = " . (int) $sourceId . "
                AND source_product_id = '" . mysqli_real_escape_string($GLOBALS['db'], $sourceProductId) . "'
                AND source_variant_id IS NULL
                LIMIT 1";
        }
        $res = db_query($sql, 'Could not check existing staged product');
        if (!$res) {
            return null;
        }
        return db_fetch_assoc($res);
    }

    public function getByStatus(string $status, int $sourceId = 0, int $limit = 100): array
    {
        $where = "status = '" . mysqli_real_escape_string($GLOBALS['db'], $status) . "'";
        if ($sourceId > 0) {
            $where .= " AND source_id = " . (int) $sourceId;
        }
        $sql = "SELECT * FROM {$this->table} WHERE {$where} ORDER BY created_ts DESC LIMIT " . (int) $limit;
        $res = db_query($sql, 'Could not list staged products');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function getSummaryByStatus(): array
    {
        $sql = "SELECT src.label AS source, src.role, s.status, COUNT(*) AS cnt
            FROM {$this->table} s
            JOIN " . TB_PREF . "ksf_product_import_sources src ON src.id = s.source_id
            GROUP BY src.id, s.status
            ORDER BY src.label, s.status";
        $res = db_query($sql, 'Could not summarize staged products');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function create(array $data): int
    {
        $sql = "INSERT INTO {$this->table} (
            source_id, source_product_id, source_variant_id, name, sku, description,
            retail_price, wholesale_price, currency, category, raw_json,
            source_updated_at, status, created_ts, updated_ts
        ) VALUES (
            " . (int) $data['source_id'] . ",
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['source_product_id']) . "',
            " . ($data['source_variant_id'] === null ? 'NULL' : "'" . mysqli_real_escape_string($GLOBALS['db'], $data['source_variant_id']) . "'") . ",
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['name']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['sku']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['description']) . "',
            " . (float) $data['retail_price'] . ",
            " . (float) $data['wholesale_price'] . ",
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['currency']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['category']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['raw_json']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['source_updated_at']) . "',
            'staged', NOW(), NOW()
        )";
        if (!db_query($sql, 'Could not create staged product')) {
            return 0;
        }
        return (int) db_insert_id();
    }

    public function update(int $id, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET
            name = '" . mysqli_real_escape_string($GLOBALS['db'], $data['name']) . "',
            sku = '" . mysqli_real_escape_string($GLOBALS['db'], $data['sku']) . "',
            description = '" . mysqli_real_escape_string($GLOBALS['db'], $data['description']) . "',
            retail_price = " . (float) $data['retail_price'] . ",
            wholesale_price = " . (float) $data['wholesale_price'] . ",
            currency = '" . mysqli_real_escape_string($GLOBALS['db'], $data['currency']) . "',
            category = '" . mysqli_real_escape_string($GLOBALS['db'], $data['category']) . "',
            raw_json = '" . mysqli_real_escape_string($GLOBALS['db'], $data['raw_json']) . "',
            source_updated_at = '" . mysqli_real_escape_string($GLOBALS['db'], $data['source_updated_at']) . "',
            updated_ts = NOW()
            WHERE id = " . (int) $id;
        return (bool) db_query($sql, 'Could not update staged product');
    }

    public function updateStatus(int $id, string $status, ?string $matchedStockId = null, int $matchedManually = 0): bool
    {
        $matchedSql = $matchedStockId === null ? '' : ", matched_stock_id = '" . mysqli_real_escape_string($GLOBALS['db'], $matchedStockId) . "', matched_manually = " . (int) $matchedManually;
        $sql = "UPDATE {$this->table} SET
            status = '" . mysqli_real_escape_string($GLOBALS['db'], $status) . "',
            updated_ts = NOW()
            {$matchedSql}
            WHERE id = " . (int) $id;
        return (bool) db_query($sql, 'Could not update staged product status');
    }

    public function deleteBySourceId(int $sourceId): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE source_id = " . (int) $sourceId;
        return (bool) db_query($sql, 'Could not delete staged products by source');
    }
}
