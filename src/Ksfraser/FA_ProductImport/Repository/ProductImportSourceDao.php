<?php
declare(strict_types=1);

namespace Ksfraser\FA_ProductImport\Repository;

/**
 * DAO for 0_ksf_product_import_sources.
 *
 * Only own-module tables are touched here. FA reference data (sales_types,
 * currencies) is read through FA-native functions, not raw SQL.
 *
 * @since 1.0.0
 * @BABOK Related: FR-PII-001
 */
class ProductImportSourceDao
{
    private $table;

    public function __construct()
    {
        $this->table = TB_PREF . 'ksf_product_import_sources';
    }

    public function getAll(): array
    {
        $sql = "SELECT * FROM {$this->table} ORDER BY role, label";
        $res = db_query($sql, 'Could not list import sources');
        $rows = [];
        while ($row = db_fetch_assoc($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function getById(int $id): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE id = " . (int) $id . " LIMIT 1";
        $res = db_query($sql, 'Could not get import source');
        if (!$res) {
            return null;
        }
        return db_fetch_assoc($res);
    }

    public function create(array $data): int
    {
        $sql = "INSERT INTO {$this->table} (
            source_type, label, role, store_url, api_key, api_secret,
            use_bearer, username, active, created_ts, updated_ts
        ) VALUES (
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['source_type']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['label']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['role']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['store_url']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['api_key']) . "',
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['api_secret']) . "',
            " . (int) $data['use_bearer'] . ",
            '" . mysqli_real_escape_string($GLOBALS['db'], $data['username']) . "',
            " . (int) $data['active'] . ",
            NOW(), NOW()
        )";
        if (!db_query($sql, 'Could not create import source')) {
            return 0;
        }
        return (int) db_insert_id();
    }

    public function update(int $id, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET
            source_type = '" . mysqli_real_escape_string($GLOBALS['db'], $data['source_type']) . "',
            label = '" . mysqli_real_escape_string($GLOBALS['db'], $data['label']) . "',
            role = '" . mysqli_real_escape_string($GLOBALS['db'], $data['role']) . "',
            store_url = '" . mysqli_real_escape_string($GLOBALS['db'], $data['store_url']) . "',
            api_key = '" . mysqli_real_escape_string($GLOBALS['db'], $data['api_key']) . "',
            api_secret = '" . mysqli_real_escape_string($GLOBALS['db'], $data['api_secret']) . "',
            use_bearer = " . (int) $data['use_bearer'] . ",
            username = '" . mysqli_real_escape_string($GLOBALS['db'], $data['username']) . "',
            active = " . (int) $data['active'] . ",
            updated_ts = NOW()
            WHERE id = " . (int) $id;
        return (bool) db_query($sql, 'Could not update import source');
    }

    public function delete(int $id): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE id = " . (int) $id;
        return (bool) db_query($sql, 'Could not delete import source');
    }

    public function updateLastError(int $id, string $error): bool
    {
        $sql = "UPDATE {$this->table} SET
            last_error = '" . mysqli_real_escape_string($GLOBALS['db'], $error) . "',
            updated_ts = NOW()
            WHERE id = " . (int) $id;
        return (bool) db_query($sql, 'Could not update source last error');
    }

    public function markFetched(int $id): bool
    {
        $sql = "UPDATE {$this->table} SET
            last_fetch = NOW(),
            last_error = NULL,
            fetch_count = fetch_count + 1,
            updated_ts = NOW()
            WHERE id = " . (int) $id;
        return (bool) db_query($sql, 'Could not mark source as fetched');
    }
}
