<?php
/**
 * PiSourcesController — list, add, edit, delete import sources.
 */

class PiSourcesController
{
    public function run(): void
    {
        global $path_to_root;

        $prefix = defined('TB_PREF') ? (string)TB_PREF : '0_';
        $db = new \Ksfraser\ModulesDAO\Db\FrontAccountingDbAdapter($prefix);

        $msg = '';

        // Delete a source
        if (isset($_POST['pi_delete_source'])) {
            check_token();
            $id = (int)($_POST['source_id'] ?? 0);
            $db->query("DELETE FROM {$prefix}ksf_product_import_sources WHERE id = :id", [':id' => $id]);
            $db->query("DELETE FROM {$prefix}ksf_product_import_staging WHERE source_id = :sid", [':sid' => $id]);
            pi_log('info', 'Source deleted', ['source_id' => $id]);
            display_notification(_('Source deleted.'));
        }

        // Add / edit a source
        if (isset($_POST['pi_save_source'])) {
            check_token();
            $id = (int)($_POST['source_id'] ?? 0);
            $sourceType = $_POST['source_type'] ?? '';
            $label = $_POST['label'] ?? '';
            $role = $_POST['role'] ?? 'competitor';
            $storeUrl = $_POST['store_url'] ?? '';
            $apiKey = $_POST['api_key'] ?? '';
            $apiSecret = $_POST['api_secret'] ?? '';
            $useBearer = isset($_POST['use_bearer']) ? 1 : 0;
            $username = $_POST['username'] ?? '';
            $password = $_POST['password'] ?? '';
            $active = isset($_POST['active']) ? 1 : 0;

            if ($label === '' || $storeUrl === '') {
                display_error(_('Label and store URL are required.'));
            } else {
                if ($id > 0) {
                    $db->query(
                        "UPDATE {$prefix}ksf_product_import_sources
                         SET source_type = :st, label = :lb, role = :rl, store_url = :su,
                             api_key = :ak, api_secret = :as, use_bearer = :ub,
                             username = :un, active = :ac, updated_ts = NOW()
                         WHERE id = :id",
                        [
                            'st' => $sourceType, 'lb' => $label, 'rl' => $role, 'su' => $storeUrl,
                            'ak' => $apiKey, 'as' => $apiSecret, 'ub' => $useBearer,
                            'un' => $username, 'ac' => $active, 'id' => $id,
                        ]
                    );
                    pi_log('info', 'Source updated', ['source_id' => $id]);
                } else {
                    $db->query(
                        "INSERT INTO {$prefix}ksf_product_import_sources
                         (source_type, label, role, store_url, api_key, api_secret, use_bearer, username, active, created_ts, updated_ts)
                         VALUES (:st, :lb, :rl, :su, :ak, :as, :ub, :un, :ac, NOW(), NOW())",
                        [
                            'st' => $sourceType, 'lb' => $label, 'rl' => $role, 'su' => $storeUrl,
                            'ak' => $apiKey, 'as' => $apiSecret, 'ub' => $useBearer,
                            'un' => $username, 'ac' => $active,
                        ]
                    );
                    $id = (int)db_insert_id();
                    pi_log('info', 'Source created', ['source_id' => $id]);
                }
                display_notification(_('Source saved.'));
            }
        }

        // Load source for edit form
        $editSource = null;
        if (isset($_GET['edit_source'])) {
            $editId = (int)$_GET['edit_source'];
            $rows = $db->query("SELECT * FROM {$prefix}ksf_product_import_sources WHERE id = :id LIMIT 1", [':id' => $editId]);
            $editSource = $rows[0] ?? null;
        }

        $sources = $db->query("SELECT * FROM {$prefix}ksf_product_import_sources ORDER BY role, label");

        page(_('Import Sources'), false, false, '', '');

        display_heading(_('Import Sources'));
        display_note(_('Sources are external catalogs (Shopify, WooCommerce, Weebly) from which we import product and pricing data. '
            . 'Mark as "supplier" if we buy from them, "competitor" if we price against them.'));

        // Save form
        start_form();
        start_table(TABLESTYLE);
        table_section_title(_($editSource !== null ? 'Edit Source' : 'Add Source'));

        $typeOptions = [
            'woocommerce' => _('WooCommerce'),
            'shopify' => _('Shopify'),
            'weebly' => _('Weebly (sitemap scraping)'),
        ];
        $selType = $editSource['source_type'] ?? 'woocommerce';
        echo "<tr><td class='label'>" . _('Source type:') . "</td><td>";
        echo '<select name="source_type" id="source_type">';
        foreach ($typeOptions as $val => $lbl) {
            $sel = $selType === $val ? ' selected' : '';
            echo "<option value='$val'$sel>$lbl</option>";
        }
        echo '</select></td></tr>';

        echo "<tr><td class='label'>" . _('Label:') . "</td><td>";
        echo '<input type="text" name="label" value="' . htmlspecialchars($editSource['label'] ?? '') . '" size="40">';
        echo '</td></tr>';

        $roleOptions = [
            'supplier' => _('Supplier (we buy from them)'),
            'competitor' => _('Competitor (we price against them)'),
        ];
        $selRole = $editSource['role'] ?? 'competitor';
        echo "<tr><td class='label'>" . _('Role:') . "</td><td>";
        echo '<select name="role">';
        foreach ($roleOptions as $val => $lbl) {
            $sel = $selRole === $val ? ' selected' : '';
            echo "<option value='$val'$sel>$lbl</option>";
        }
        echo '</select></td></tr>';

        echo "<tr><td class='label'>" . _('Store URL:') . "</td><td>";
        echo '<input type="text" name="store_url" value="' . htmlspecialchars($editSource['store_url'] ?? '') . '" size="60">';
        echo '<span style="color:#999;font-size:11px;"> ' . _('e.g. https://scottshighland.com or https://mystore.myshopify.com') . '</span>';
        echo '</td></tr>';

        echo "<tr><td class='label'>" . _('API Key / Consumer Key:') . "</td><td>";
        echo '<input type="text" name="api_key" value="' . htmlspecialchars($editSource['api_key'] ?? '') . '" size="60">';
        echo '</td></tr>';

        echo "<tr><td class='label'>" . _('API Secret / Consumer Secret / Access Token:') . "</td><td>";
        echo '<input type="text" name="api_secret" value="' . htmlspecialchars($editSource['api_secret'] ?? '') . '" size="60">';
        echo '</td></tr>';

        $checkedBearer = !empty($editSource['use_bearer']) ? ' checked' : '';
        echo "<tr><td class='label'>" . _('Shopify Bearer token:') . "</td><td>";
        echo "<label><input type='checkbox' name='use_bearer' value='1'$checkedBearer> " . _('Use X-Shopify-Access-Token (Bearer) instead of Basic auth') . "</label>";
        echo '</td></tr>';

        echo "<tr><td class='label'>" . _('Login username:') . "</td><td>";
        echo '<input type="text" name="username" value="' . htmlspecialchars($editSource['username'] ?? '') . '" size="40">';
        echo '<span style="color:#999;font-size:11px;"> ' . _('For sites requiring login to see wholesale prices') . '</span>';
        echo '</td></tr>';

        echo "<tr><td class='label'>" . _('Login password:') . "</td><td>";
        echo '<input type="password" name="password" value="" size="40">';
        echo '<span style="color:#999;font-size:11px;"> ' . _('Leave blank to keep existing password') . '</span>';
        echo '</td></tr>';

        $checkedActive = !empty($editSource['active']) ? ' checked' : '';
        echo "<tr><td class='label'>" . _('Active:') . "</td><td>";
        echo "<label><input type='checkbox' name='active' value='1'$checkedActive> " . _('Enable fetching from this source') . "</label>";
        echo '</td></tr>';

        if ($editSource !== null) {
            echo '<input type="hidden" name="source_id" value="' . (int)$editSource['id'] . '">';
        }

        end_table(1);
        br();

        submit_center_first('pi_save_source', _($editSource !== null ? 'Update Source' : 'Add Source'));
        end_form();

        br(2);

        // Source list
        start_table(TABLESTYLE);
        table_section_title(_('Configured Sources'));

        if (empty($sources)) {
            echo "<tr><td colspan='8'>" . _('No sources configured. Add one above.') . "</td></tr>";
        } else {
            $th = [_('Label'), _('Type'), _('Role'), _('Store URL'), _('Last Fetch'), _('Errors'), _('Active'), _('Actions')];
            table_header($th);

            $k = 0;
            foreach ($sources as $s) {
                alt_table_row_color($k);
                label_cell(htmlspecialchars((string)$s['label']));
                label_cell(ucfirst((string)$s['source_type']));
                $roleColor = $s['role'] === 'supplier' ? 'green' : '#999';
                label_cell("<span style='color:$roleColor;'><strong>" . ucfirst((string)$s['role']) . "</strong></span>");
                label_cell(htmlspecialchars((string)$s['store_url']));
                $lf = $s['last_fetch'] ?? null;
                label_cell($lf ? date('Y-m-d H:i', strtotime($lf)) : _('never'));
                $err = $s['last_error'] ?? null;
                if ($err) {
                    label_cell('<span style="color:red;" title="' . htmlspecialchars($err) . '">Error</span>');
                } else {
                    label_cell(_('none'));
                }
                label_cell((int)$s['active'] === 1 ? _('Yes') : _('No'));

                echo '<td>';
                echo '<form method="post" style="display:inline;margin:0;">';
                echo '<input type="hidden" name="pi_delete_source" value="1">';
                echo '<input type="hidden" name="source_id" value="' . (int)$s['id'] . '">';
                echo '<input type="submit" value="' . _('Delete') . '" style="font-size:10px;padding:2px 6px;background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;border-radius:3px;" onclick="return confirm(\'' . _('Delete this source and all its staged products?') . '\')">';
                echo '</form> ';
                echo "<a href='?edit_source=" . (int)$s['id'] . "' class='button' style='font-size:10px;padding:2px 6px;'>" . _('Edit') . "</a>";
                echo '</td>';
                end_row();
                $k = 1 - $k;
            }
        }
        end_table(1);

        page_end();
    }
}
