<?php
/**
 * PiMatchController — match staged products to existing FA stock_items.
 */

class PiMatchController
{
    public function run(): void
    {
        global $path_to_root;

        $stagingDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportStagingDao();
        $matchDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportMatchDao();
        $sourceDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportSourceDao();
        $referenceDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportReferenceDao();

        $msg = '';

        // Confirm a match (user designates stock_id for a staged product)
        if (isset($_POST['pi_confirm_match'])) {
            check_token();
            $stagingId = (int)($_POST['staging_id'] ?? 0);
            $stockId = $_POST['stock_id'] ?? '';
            $matchType = $_POST['match_type'] ?? 'manual';
            $matchedBy = $_SESSION['user'] ?? 'system';

            // Get staging row
            $staging = $stagingDao->getById($stagingId);
            if ($staging === null) {
                display_error(_('Staged product not found.'));
            } else {
                // Upsert match
                $existing = $matchDao->findByStagingAndStock($stagingId, $stockId);
                if ($existing === null) {
                    $matchDao->create($stagingId, $stockId, $matchType, $matchedBy);
                }

                // Update staging row
                $stagingDao->updateStatus($stagingId, 'matched', $stockId, 1);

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
            $stagingDao->updateStatus($stagingId, 'rejected');
            pi_log('info', 'Staged product rejected', ['staging_id' => $stagingId]);
            display_notification(_('Rejected.'));
        }

        // Auto-match: find stock_items with same SKU or similar name
        if (isset($_POST['pi_auto_match'])) {
            check_token();
            $sourceId = (int)($_POST['source_id'] ?? 0);
            $threshold = (float)($_POST['threshold'] ?? 70.0);

            $staged = $stagingDao->getByStatus('staged', $sourceId);

            $autoMatched = 0;
            foreach ($staged as $s) {
                $stockId = $this->findBestMatch($referenceDao, $s, $threshold);
                if ($stockId !== null) {
                    // Check if match already exists
                    $existing = $matchDao->findByStagingAndStock((int)$s['id'], $stockId);
                    if ($existing === null) {
                        $matchDao->create((int)$s['id'], $stockId, 'similar', 'system');
                    }
                    $stagingDao->updateStatus((int)$s['id'], 'matched', $stockId, 0);
                    $autoMatched++;
                }
            }
            pi_log('info', 'Auto-match completed', ['auto_matched' => $autoMatched]);
            display_notification(_('Auto-matched ') . $autoMatched . _(' products.'));
        }

        // Load staged products needing review
        $sourceFilter = (int)($_GET['source_id'] ?? 0);
        $statusFilter = $_GET['status'] ?? 'staged';

        $staged = $stagingDao->getByStatus($statusFilter, $sourceFilter > 0 ? $sourceFilter : 0);

        // Sources for filter
        $sources = $sourceDao->getAll();

        // All stock_items for matching dropdown
        $stockItems = $referenceDao->getStockItems();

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
                // Find source label
                $sourceLabel = '';
                foreach ($sources as $src) {
                    if ((int)$src['id'] === (int)($s['source_id'] ?? 0)) {
                        $sourceLabel = $src['label'];
                        break;
                    }
                }
                label_cell(htmlspecialchars($sourceLabel));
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
    private function findBestMatch($referenceDao, array $staged, float $threshold): ?string
    {
        // 1) Exact SKU match
        $sku = $staged['sku'] ?? null;
        if ($sku !== null && $sku !== '') {
            $stockItems = $referenceDao->getStockItems();
            foreach ($stockItems as $si) {
                if ((string)$si['stock_id'] === $sku) {
                    return $sku;
                }
            }
        }

        // 2) Name similarity (similar_text) against all stock_items
        $name = (string)($staged['name'] ?? '');
        if ($name === '') {
            return null;
        }

        $allStock = $referenceDao->getStockItems();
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
