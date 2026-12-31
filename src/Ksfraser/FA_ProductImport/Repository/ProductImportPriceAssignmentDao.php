<?php
declare(strict_types=1);

namespace Ksfraser\FA_ProductImport\Repository;

/**
 * DAO for 0_ksf_product_import_price_assignments.
 *
 * Only own-module tables are touched here. Writes to the FA `prices` table
 * (price book commits) are routed through the NativeResponder `FaItemPriceNative`
 * wrapper, not raw SQL.
 *
 * @since 1.0.0
 * @BABOK Related: FR-PII-004
 */
class ProductImportPriceAssignmentDao
{
    private $table;

    public function __construct()
    {
        $this->table = TB_PREF . 'ksf_product_import_price_assignments';
    }

    public function findByMatchSalesTypeCurrency(int $matchId, int $salesTypeId, string $currency): ?array
    {
        $sql = "SELECT id FROM {$this->table}
            WHERE match_id = " . (int) $matchId . "
            AND sales_type_id = " . (int) $salesTypeId . "
            AND curr_abrev = '" . mysqli_real_escape_string($GLOBALS['db'], $currency) . "'
            LIMIT 1";
        $res = db_query($sql, 'Could not check existing price assignment');
        if (!$res) {
            return null;
        }
        return db_fetch_assoc($res);
    }

    public function create(array $data): bool
    {
        $sql = "INSERT INTO {$this->table}
            (match_id, sales_type_id, curr_abrev, price_source, price, markup_pct, strategy, active, created_ts, updated_ts)
            VALUES (
                " . (int) $data['match_id'] . ",
                " . (int) $data['sales_type_id'] . ",
                '" . mysqli_real_escape_string($GLOBALS['db'], $data['curr_abrev']) . "',
                '" . mysqli_real_escape_string($GLOBALS['db'], $data['price_source']) . "',
                " . (float) $data['price'] . ",
                " . ($data['markup_pct'] === null ? 'NULL' : (float) $data['markup_pct']) . ",
                '" . mysqli_real_escape_string($GLOBALS['db'], $data['strategy']) . "',
                " . (int) $data['active'] . ",
                NOW(), NOW()
            )";
        return (bool) db_query($sql, 'Could not create price assignment');
    }

    public function update(int $id, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET
            price_source = '" . mysqli_real_escape_string($GLOBALS['db'], $data['price_source']) . "',
            price = " . (float) $data['price'] . ",
            markup_pct = " . ($data['markup_pct'] === null ? 'NULL' : (float) $data['markup_pct']) . ",
            strategy = '" . mysqli_real_escape_string($GLOBALS['db'], $data['strategy']) . "',
            active = " . (int) $data['active'] . ",
            updated_ts = NOW()
            WHERE id = " . (int) $id;
        return (bool) db_query($sql, 'Could not update price assignment');
    }

    public function delete(int $id): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE id = " . (int) $id;
        return (bool) db_query($sql, 'Could not delete price assignment');
    }

    public function getActiveAssignments(): array
    {
        $sql = "SELECT pa.*, m.stock_id, m.staging_id
            FROM {$this->table} pa
            JOIN " . TB_PREF . "ksf_product_import_matches m ON m.id = pa.match_id
            WHERE pa.active = 1";
        $res = db_query($sql, 'Could not list active price assignments');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function getAssignmentsForView(int $limit = 200): array
    {
        $sql = "SELECT pa.*, m.stock_id
            FROM {$this->table} pa
            JOIN " . TB_PREF . "ksf_product_import_matches m ON m.id = pa.match_id
            ORDER BY pa.created_ts DESC LIMIT " . (int) $limit;
        $res = db_query($sql, 'Could not list price assignments');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }
}
