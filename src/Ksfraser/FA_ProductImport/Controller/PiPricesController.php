<?php
/**
 * PiPricesController — assign price books and pricing strategies to matched products.
 */

class PiPricesController
{
    public function run(): void
    {
        global $path_to_root;

        $priceDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportPriceAssignmentDao();
        $matchDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportMatchDao();
        $referenceDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportReferenceDao();

        $msg = '';

        // Save price assignment
        if (isset($_POST['pi_save_price'])) {
            check_token();
            $matchId = (int)($_POST['match_id'] ?? 0);
            $salesTypeId = (int)($_POST['sales_type_id'] ?? 0);
            $currency = $_POST['currency'] ?? 'CAD';
            $priceSource = $_POST['price_source'] ?? 'retail';
            $price = (float)($_POST['price'] ?? 0);
            $markupPct = $_POST['markup_pct'] === '' ? null : (float)$_POST['markup_pct'];
            $strategy = $_POST['strategy'] ?? 'fixed';
            $active = isset($_POST['active']) ? 1 : 0;

            if ($matchId <= 0 || $salesTypeId <= 0) {
                display_error(_('Match and price book are required.'));
            } else {
                $existing = $priceDao->findByMatchSalesTypeCurrency($matchId, $salesTypeId, $currency);
                if ($existing === null) {
                    $priceDao->create([
                        'match_id' => $matchId,
                        'sales_type_id' => $salesTypeId,
                        'curr_abrev' => $currency,
                        'price_source' => $priceSource,
                        'price' => $price,
                        'markup_pct' => $markupPct,
                        'strategy' => $strategy,
                        'active' => $active,
                    ]);
                } else {
                    $priceDao->update((int)$existing['id'], [
                        'price_source' => $priceSource,
                        'price' => $price,
                        'markup_pct' => $markupPct,
                        'strategy' => $strategy,
                        'active' => $active,
                    ]);
                }
                pi_log('info', 'Price assignment saved', [
                    'match_id' => $matchId,
                    'sales_type_id' => $salesTypeId,
                    'price' => $price,
                ]);
                display_notification(_('Price saved.'));
            }
        }

        // Delete a price assignment
        if (isset($_POST['pi_delete_price'])) {
            check_token();
            $id = (int)($_POST['price_id'] ?? 0);
            $priceDao->delete($id);
            display_notification(_('Price assignment deleted.'));
        }

        // Commit prices to FA prices table via NativeResponder wrapper
        if (isset($_POST['pi_commit_prices'])) {
            check_token();
            $commited = 0;
            $rows = $priceDao->getActiveAssignments();
            $wrapper = new \ksfraser\FrontAccounting\NativeResponder\Native\FaItemPriceNative();
            foreach ($rows as $r) {
                $result = $wrapper->dispatch('CREATE_ITEM_PRICE', [
                    'stock_id' => (string)$r['stock_id'],
                    'sales_type_id' => (int)$r['sales_type_id'],
                    'curr_abrev' => (string)$r['curr_abrev'],
                    'price' => (float)$r['price'],
                ]);
                if ($result instanceof \ksfraser\FrontAccounting\NativeResponder\Response\ErrorResult) {
                    pi_log('error', 'Failed to commit price', [
                        'stock_id' => $r['stock_id'],
                        'error' => $result->getMessage() ?? '',
                    ]);
                } else {
                    $commited++;
                }
            }
            pi_log('info', 'Prices committed to FA', ['committed' => $commited]);
            display_notification(_('Committed ') . $commited . _(' prices to FA price books.'));
        }

        // Load matched products that don't yet have price assignments
        $matches = $matchDao->getMatchesWithoutPrices();

        // Load existing price assignments
        $assignments = $priceDao->getAssignmentsForView();

        // Sales types (price books)
        $salesTypes = $referenceDao->getSalesTypes();

        // Currencies
        $currencies = $referenceDao->getCurrencies();

        page(_('Price Assignments'), false, false, '', '');

        display_heading(_('Assign Price Books'));

        display_note(_('Match staged products to FA stock_items on the Match tab, then assign them to price books (sales types) here. '
            . 'Prices can be committed to the FA prices table for use in purchasing and sales.'));

        // Commit form
        start_table(TABLESTYLE);
        table_section_title(_('Commit to FA Price Books'));

        start_form();
        submit_center_first('pi_commit_prices', _('Commit All Active Prices to FA'));
        end_form();

        end_table(1);
        br();

        // Match-to-price form
        start_table(TABLESTYLE);
        table_section_title(_('Assign Price to Matched Product'));

        if (empty($matches)) {
            echo "<tr><td colspan='9'>" . _('No matched products available. Go to the Match tab first.') . "</td></tr>";
        } else {
            $th = [_('Match #'), _('Stock ID'), _('Source Product'), _('Role'), _('Retail Price'), _('Wholesale Price'), _('Price Book'), _('Currency'), _('Actions')];
            table_header($th);

            $k = 0;
            foreach ($matches as $m) {
                alt_table_row_color($k);
                label_cell((int)$m['match_id']);
                label_cell(htmlspecialchars((string)$m['stock_id']));
                label_cell(htmlspecialchars((string)$m['source_name']));
                $roleColor = $m['source_role'] === 'supplier' ? 'green' : '#999';
                label_cell("<span style='color:$roleColor;'>" . ucfirst((string)$m['source_role']) . "</span>");
                $retail = $m['retail_price'] ?? null;
                label_cell($retail !== null ? number_format((float)$retail, 2) : _('—'));
                $wholesale = $m['wholesale_price'] ?? null;
                label_cell($wholesale !== null ? number_format((float)$wholesale, 2) : _('—'));

                // Check if already has assignment for this stock_id
                $existingAssign = null;
                foreach ($assignments as $a) {
                    if ($a['stock_id'] === $m['stock_id']) {
                        $existingAssign = $a;
                        break;
                    }
                }

                echo '<td>';
                echo '<form method="post" style="display:inline;margin:0;">';
                echo '<input type="hidden" name="pi_save_price" value="1">';
                echo '<input type="hidden" name="match_id" value="' . (int)$m['match_id'] . '">';
                echo '<select name="sales_type_id">';
                foreach ($salesTypes as $st) {
                    $sel = ($existingAssign && (int)$a['sales_type_id'] === (int)$st['id']) ? ' selected' : '';
                    echo "<option value='{$st['id']}'$sel>{$st['name']}</option>";
                }
                echo '</select>';

                echo '<select name="currency">';
                foreach ($currencies as $c) {
                    $sel = ($existingAssign && (string)$a['curr_abrev'] === (string)$c['curr_abrev']) ? ' selected' : '';
                    echo "<option value='{$c['curr_abrev']}'$sel>{$c['curr_abrev']}</option>";
                }
                echo '</select>';

                $defaultPrice = $existingAssign ? (float)$a['price'] : (($m['wholesale_price'] ?? null) !== null ? (float)$m['wholesale_price'] : ((float)($m['retail_price'] ?? 0)));
                echo '<input type="number" name="price" step="0.0001" value="' . number_format($defaultPrice, 4) . '" size="10">';

                echo '<input type="hidden" name="price_source" value="retail">';
                echo '<input type="hidden" name="strategy" value="fixed">';
                echo '<input type="submit" value="' . _('Save') . '" style="font-size:10px;padding:2px 6px;">';
                echo '</form>';
                echo '</td>';

                echo '<td>';
                if ($existingAssign) {
                    echo '<form method="post" style="display:inline;margin:0;">';
                    echo '<input type="hidden" name="pi_delete_price" value="1">';
                    echo '<input type="hidden" name="price_id" value="' . (int)$existingAssign['id'] . '">';
                    echo '<input type="submit" value="' . _('Delete') . '" style="font-size:10px;padding:2px 6px;background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;border-radius:3px;">';
                    echo '</form>';
                } else {
                    echo _('—');
                }
                echo '</td>';
                end_row();
                $k = 1 - $k;
            }
        }
        end_table(1);

        // Existing assignments
        br(2);
        start_table(TABLESTYLE);
        table_section_title(_('Existing Price Assignments'));

        if (empty($assignments)) {
            echo "<tr><td colspan='8'>" . _('No price assignments yet.') . "</td></tr>";
        } else {
            $th = [_('Match #'), _('Stock ID'), _('Price Book'), _('Currency'), _('Price Source'), _('Price'), _('Strategy'), _('Active')];
            table_header($th);

            $k = 0;
            foreach ($assignments as $a) {
                alt_table_row_color($k);
                label_cell((int)$a['match_id']);
                label_cell(htmlspecialchars((string)$a['stock_id']));
                label_cell((int)$a['sales_type_id']);
                label_cell((string)$a['curr_abrev']);
                label_cell(ucfirst((string)$a['price_source']));
                label_cell(number_format((float)$a['price'], 4));
                label_cell($a['strategy'] ?? _('—'));
                label_cell((int)$a['active'] === 1 ? _('Yes') : _('No'));
                end_row();
                $k = 1 - $k;
            }
        }
        end_table(1);

        page_end();
    }
}
