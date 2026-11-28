<?php
/**
 * PiMatchController — match staged products to existing FA stock_items.
 */

class PiMatchController
{
    public function run(): void
    {
        global $path_to_root;

        $prefix = defined('TB_PREF') ? (string)TB_PREF : '0_';
        $db = new \Ksfraser\ModulesDAO\Db\FrontAccountingDbAdapter($prefix);

        $msg = '';

        // Confirm a match (user designates stock_id for a staged product)
        if (isset($_POST['pi_confirm_match'])) {
            check_token();
            $stagingId = (int)($_POST['staging_id'] ?? 0);
            $stockId = $_POST['stock_id'] ?? '';
            $matchType = $_POST['match_type'] ?? 'manual';
            $matchedBy = $_SESSION['user'] ?? 'system';

            // Get staging row
            $rows = $db->query(
                "SELECT * FROM {$prefix}ksf_product_import_staging WHERE id = :id LIMIT 1",
                [':id' => $stagingId]
            );
            if (empty($rows)) {
                display_error(_('Staged product not found.'));
            } else {
                $staging = $rows[0];

                // Upsert match
                $existing = $db->query(
                    "SELECT id FROM {$prefix}ksf_product_import_matches WHERE staging_id = :sid AND stock_id = :sid2 LIMIT 1",
                    [':sid' => $stagingId, ':sid2' => $stockId]
                );
                if (empty($existing)) {
                    $db->query(
                        "INSERT INTO {$prefix}ksf_product_import_matches
                         (staging_id, stock_id, match_type, matched_by, matched_at)
                         VALUES (:sid, :sid2, :mt, :mb, NOW())",
                        [':sid' => $stagingId, ':sid2' => $stockId, ':mt' => $matchType, ':mb' => $matchedBy]
                    );
                }

                // Update staging row
                $db->query(
                    "UPDATE {$prefix}ksf_product_import_staging
                     SET status = 'matched', matched_stock_id = :ms, matched_manually = 1, updated_ts = NOW()
                     WHERE id = :id",
                    [':ms' => $stockId, ':id' => $stagingId]
                );

                pi_log('info', 'Match confirmed', [
                    'staging_id' => $stagingId,
                    'stock_id' => $stockId,
                    'match_type' => $matchType,
                ]);
                display_notification(_('Matched to ') . htmlspecialchars($stockId) . '.');
            }
        }

        // Reject a staged product
        if (isset($_POST['pi_reject'])) {
            check_token();
            $stagingId = (int)($_POST['staging_id'] ?? 0);
            $db->query(
                "UPDATE {$prefix}ksf_product_import_staging
                 SET status = 'rejected', updated_ts = NOW()
                 WHERE id = :id",
                [':id' => $stagingId]
            );
            pi_log('info', 'Staged product rejected', ['staging_id' => $stagingId]);
            display_notification(_('Rejected.'));
        }

        // Auto-match: find stock_items with same SKU or similar name
        if (isset($_POST['pi_auto_match'])) {
            check_token();
            $sourceId = (int)($_POST['source_id'] ?? 0);
            $threshold = (float)($_POST['threshold'] ?? 70.0);

            $where = "s.status = 'staged'";
            $params = [];
            if ($sourceId > 0) {
                $where .= " AND s.source_id = :sid";
                $params['sid'] = $sourceId;
            }

            $staged = $db->query(
                "SELECT s.*, src.label AS source_label
                 FROM {$prefix}ksf_product_import_staging s
                 JOIN {$prefix}ksf_product_import_sources src ON src.id = s.source_id
                 WHERE $where
                 ORDER BY s.created_ts DESC",
                $params
            );

            $autoMatched = 0;
            foreach ($staged as $s) {
                $stockId = $this->findBestMatch($db, $s, $threshold);
                if ($stockId !== null) {
                    // Check if match already exists
                    $existing = $db->query(
                        "SELECT id FROM {$prefix}ksf_product_import_matches WHERE staging_id = :sid AND stock_id = :sid2 LIMIT 1",
                        [':sid' => (int)$s['id'], ':sid2' => $stockId]
                    );
                    if (empty($existing)) {
                        $db->query(
                            "INSERT INTO {$prefix}ksf_product_import_matches
                             (staging_id, stock_id, match_type, matched_by, matched_at)
                             VALUES (:sid, :sid2, 'similar', 'system', NOW())",
                            [':sid' => (int)$s['id'], ':sid2' => $stockId]
                        );
                    }
                    $db->query(
                        "UPDATE {$prefix}ksf_product_import_staging
                         SET status = 'matched', matched_stock_id = :ms, matched_manually = 0, updated_ts = NOW()
                         WHERE id = :id",
                        [':ms' => $stockId, ':id' => (int)$s['id']]
                    );
                    $autoMatched++;
                }
            }
            pi_log('info', 'Auto-match completed', ['auto_matched' => $autoMatched]);
            display_notification(_('Auto-matched ') . $autoMatched . _(' products.'));
        }

        // Load staged products needing review
        $sourceFilter = (int)($_GET['source_id'] ?? 0);
        $statusFilter = $_GET['status'] ?? 'staged';

        $where = "s.status = :st";
        $params = [':st' => $statusFilter];
        if ($sourceFilter > 0) {
            $where .= " AND s.source_id = :sid";
            $params['sid'] = $sourceFilter;
        }

        $staged = $db->query(
            "SELECT s.*, src.label AS source_label, src.role AS source_role
             FROM {$prefix}ksf_product_import_staging s
             JOIN {$prefix}ksf_product_import_sources src ON src.id = s.source_id
             WHERE $where
             ORDER BY s.created_ts DESC
             LIMIT 100",
            $params
        );

        // Sources for filter
        $sources = $db->query("SELECT id, label, role FROM {$prefix}ksf_product_import_sources ORDER BY label");

        // All stock_items for matching dropdown
        $stockItems = $db->query(
            "SELECT stock_id, description FROM {$prefix}stock_items ORDER BY stock_id LIMIT 500"
        );

        page(_('Match Products'), false, false, '', '');

        display_heading(_('Match Staged Products to Stock Items'));

        // Auto-match form
        start_table(TABLESTYLE);
        table_section_title(_('Auto-Match'));

        start_form();
        echo "<tr><td class='label'>" . _('Source:') . "</td><td>";
        echo '<select name="source_id">';
        echo '<option value="0">' . _('All sources') . '</option>';
        foreach ($sources as $s) {
            echo "<option value='{$s['id']}'>{$s['label']}</option>";
        }
        echo '</select></td></tr>';

        echo "<tr><td class='label'>" . _('Name similarity threshold (0-100):') . "</td><td>";
        echo '<input type="number" name="threshold" value="70" min="0" max="100" size="5">';
        echo '</td></tr>';

        end_table(1);
        br();
        submit_center_first('pi_auto_match', _('Auto-Match by SKU/Name'));
        end_form();

        br(2);

        // Staged products list
        start_table(TABLESTYLE);
        table_section_title(_('Staged Products Awaiting Match'));

        if (empty($staged)) {
            echo "<tr><td colspan='8'>" . _('No staged products to match. Run a fetch first.') . "</td></tr>";
        } else {
            $th = [_('Source'), _('Source ID'), _('SKU'), _('Name'), _('Retail Price'), _('Wholesale Price'), _('Match To'), _('Actions')];
            table_header($th);

            $k = 0;
            foreach ($staged as $s) {
                alt_table_row_color($k);
                label_cell(htmlspecialchars((string)$s['source_label']));
                label_cell(htmlspecialchars((string)$s['source_product_id']));
                label_cell(htmlspecialchars((string)($s['sku'] ?? '')));
                label_cell(htmlspecialchars((string)$s['name']));
                $retail = $s['retail_price'] ?? null;
                label_cell($retail !== null ? number_format((float)$retail, 2) : _('—'));
                $wholesale = $s['wholesale_price'] ?? null;
                label_cell($wholesale !== null ? number_format((float)$wholesale, 2) : _('—'));

                // Match dropdown
                $alreadyMatched = $s['matched_stock_id'] ?? null;
                echo '<td>';
                echo '<form method="post" style="display:inline;margin:0;">';
                echo '<input type="hidden" name="pi_confirm_match" value="1">';
                echo '<input type="hidden" name="staging_id" value="' . (int)$s['id'] . '">';
                echo '<select name="stock_id">';
                foreach ($stockItems as $si) {
                    $sel = ($alreadyMatched === $si['stock_id']) ? ' selected' : '';
                    echo "<option value='" . htmlspecialchars($si['stock_id']) . "'$sel>" . htmlspecialchars($si['stock_id']) . ' — ' . htmlspecialchars($si['description'] ?? '') . "</option>";
                }
                echo '</select>';
                echo '<input type="hidden" name="match_type" value="manual">';
                echo '<input type="submit" value="' . _('Match') . '" style="font-size:10px;padding:2px 6px;">';
                echo '</form>';

                if ($alreadyMatched !== null) {
                    echo ' <span style="color:green;">✓ ' . htmlspecialchars($alreadyMatched) . '</span>';
                }
                echo '</td>';

                echo '<td>';
                echo '<form method="post" style="display:inline;margin:0;">';
                echo '<input type="hidden" name="pi_reject" value="1">';
                echo '<input type="hidden" name="staging_id" value="' . (int)$s['id'] . '">';
                echo '<input type="submit" value="' . _('Reject') . '" style="font-size:10px;padding:2px 6px;background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;border-radius:3px;">';
                echo '</form>';
                echo '</td>';
                end_row();
                $k = 1 - $k;
            }
        }
        end_table(1);

        page_end();
    }

    /**
     * Find the best matching stock_id for a staged product.
     * First tries exact SKU match, then name similarity via similar_text.
     *
     * @return string|null Best matching stock_id or null
     */
    private function findBestMatch($db, array $staged, float $threshold): ?string
    {
        $prefix = $db->getTablePrefix();

        // 1) Exact SKU match
        $sku = $staged['sku'] ?? null;
        if ($sku !== null && $sku !== '') {
            $rows = $db->query(
                "SELECT stock_id FROM {$prefix}stock_items WHERE stock_id = :sku LIMIT 1",
                [':sku' => $sku]
            );
            if (!empty($rows)) {
                return (string)$rows[0]['stock_id'];
            }
        }

        // 2) Name similarity (similar_text) against all stock_items
        $name = (string)($staged['name'] ?? '');
        if ($name === '') {
            return null;
        }

        $allStock = $db->query("SELECT stock_id, description FROM {$prefix}stock_items", []);
        $best = null;
        $bestScore = 0.0;

        foreach ($allStock as $si) {
            $desc = (string)($si['description'] ?? '');
            $stockId = (string)$si['stock_id'];
            if ($desc === '' && $stockId === '') {
                continue;
            }

            // Compare against description first
            $score = 0.0;
            if ($desc !== '') {
                similar_text($name, $desc, $pct);
                $score = (float)$pct;
            }
            // Also compare against stock_id
            similar_text($name, $stockId, $pct2);
            $score = max($score, (float)$pct2);

            if ($score >= $threshold && $score > $bestScore) {
                $bestScore = $score;
                $best = $stockId;
            }
        }

        return $best;
    }
}
