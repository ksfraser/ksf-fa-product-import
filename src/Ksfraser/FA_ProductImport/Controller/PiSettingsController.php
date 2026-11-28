<?php
/**
 * PiSettingsController — global settings for product import.
 */

class PiSettingsController
{
    public function run(): void
    {
        $msg = '';
        $msgType = '';

        if (isset($_POST['pi_save_settings'])) {
            check_token();
            $defaultSalesType = (int)($_POST['default_sales_type_id'] ?? 0);
            $defaultCurrency = $_POST['default_currency'] ?? 'CAD';
            $autoMatchThreshold = (float)($_POST['auto_match_threshold'] ?? 70.0);
            $markupPct = (float)($_POST['default_markup_pct'] ?? 0.0);

            $ok = true;
            if (!pi_set_pref('default_sales_type_id', (string)$defaultSalesType)) $ok = false;
            if (!pi_set_pref('default_currency', $defaultCurrency)) $ok = false;
            if (!pi_set_pref('auto_match_threshold', (string)$autoMatchThreshold)) $ok = false;
            if (!pi_set_pref('default_markup_pct', (string)$markupPct)) $ok = false;

            if ($ok) {
                $msg = _('Settings saved.');
                $msgType = 'success';
                pi_log('info', 'Settings saved', [
                    'default_sales_type_id' => $defaultSalesType,
                    'default_currency' => $defaultCurrency,
                    'auto_match_threshold' => $autoMatchThreshold,
                    'default_markup_pct' => $markupPct,
                ]);
            } else {
                $msg = _('Failed to save settings.');
                $msgType = 'error';
            }
        }

        $defaultSalesType = pi_get_pref('default_sales_type_id') ?? '1';
        $defaultCurrency = pi_get_pref('default_currency') ?? 'CAD';
        $autoMatchThreshold = pi_get_pref('auto_match_threshold') ?? '70';
        $markupPct = pi_get_pref('default_markup_pct') ?? '0';

        if ($msg !== '') {
            if ($msgType === 'success') {
                display_notification($msg);
            } else {
                display_error($msg);
            }
        }

        // Sales types
        $prefix = defined('TB_PREF') ? (string)TB_PREF : '0_';
        $db = new \Ksfraser\ModulesDAO\Db\FrontAccountingDbAdapter($prefix);
        $salesTypes = $db->query("SELECT id, name FROM {$prefix}sales_types WHERE inactive = 0 ORDER BY name");
        $currencies = $db->query("SELECT curr_abrev FROM {$prefix}currencies ORDER BY curr_abrev");

        page(_('Product Import Settings'), false, false, '', '');

        display_heading(_('Product Import Settings'));

        start_form();
        start_table(TABLESTYLE);
        table_section_title(_('Defaults'));

        echo "<tr><td class='label'>" . _('Default price book:') . "</td><td>";
        echo '<select name="default_sales_type_id">';
        foreach ($salesTypes as $st) {
            $sel = (string)$st['id'] === $defaultSalesType ? ' selected' : '';
            echo "<option value='{$st['id']}'$sel>{$st['name']}</option>";
        }
        echo '</select></td></tr>';

        echo "<tr><td class='label'>" . _('Default currency:') . "</td><td>";
        echo '<select name="default_currency">';
        foreach ($currencies as $c) {
            $sel = (string)$c['curr_abrev'] === $defaultCurrency ? ' selected' : '';
            echo "<option value='{$c['curr_abrev']}'$sel>{$c['curr_abrev']}</option>";
        }
        echo '</select></td></tr>';

        echo "<tr><td class='label'>" . _('Auto-match threshold (0-100):') . "</td><td>";
        echo '<input type="number" name="auto_match_threshold" value="' . htmlspecialchars($autoMatchThreshold) . '" min="0" max="100" size="5">';
        echo '<span style="color:#999;font-size:11px;"> ' . _('Minimum name similarity for auto-matching.') . '</span>';
        echo '</td></tr>';

        echo "<tr><td class='label'>" . _('Default markup %:') . "</td><td>";
        echo '<input type="number" name="default_markup_pct" step="0.01" value="' . htmlspecialchars($markupPct) . '" size="8">';
        echo '<span style="color:#999;font-size:11px;"> ' . _('Default markup applied to source prices.') . '</span>';
        echo '</td></tr>';

        end_table(1);
        br();

        submit_center_first('pi_save_settings', _('Save Settings'));
        end_form();

        br(2);

        start_table(TABLESTYLE);
        table_section_title(_('Pricing Strategies'));

        display_note(_('When assigning prices from competitor sources, you can use a strategy instead of a fixed price:'));
        $strategies = [
            'fixed' => _('Fixed price — use the entered price as-is'),
            'competitor_top' => _('Competitor top — price at the highest competitor price'),
            'competitor_middle' => _('Competitor middle — price at the median competitor price'),
            'competitor_bottom' => _('Competitor bottom — price at the lowest competitor price'),
            'competitor_average' => _('Competitor average — price at the average of all competitor prices'),
        ];
        foreach ($strategies as $key => $desc) {
            echo "<tr><td><strong>" . ucfirst(str_replace('_', ' ', $key)) . ":</strong></td><td>" . $desc . "</td></tr>";
        }
        end_table(1);

        page_end();
    }
}
