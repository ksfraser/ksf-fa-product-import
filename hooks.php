<?php
/**
 * ksf_FA_product_import — FA module hooks for product catalog import.
 *
 * Security areas:
 *   SA_PRODUCT_IMPORT_VIEW   — view sources, staged products, matches
 *   SA_PRODUCT_IMPORT_MANAGE — add sources, run fetches, confirm matches, assign price books
 */

define('SS_ksf_FA_ProductImport', 132 << 8);

$autoload_path = dirname(__FILE__) . '/vendor/autoload.php';
if (file_exists($autoload_path)) {
    require_once $autoload_path;
}

require_once __DIR__ . '/ComposerDependencies.php';
\Ksfraser\FrontAccounting\ProductImport\Utils\ComposerDependencies::ensure(__DIR__);

require_once __DIR__ . '/includes/db.inc';

class hooks_ksf_FA_ProductImport extends hooks
{
    var $module_name = 'ksf_FA_ProductImport';

    function install_tabs($app)
    {
        set_ext_domain('modules/ksf_FA_product_import');
        $app->add_application(new product_import_app());
        set_ext_domain();
    }

    function install_options($app)
    {
    }

    function preload()
    {
        global $security_areas;

        if (!isset($security_areas['SA_PRODUCT_IMPORT_VIEW'])) {
            $security_areas['SA_PRODUCT_IMPORT_VIEW'] = [SS_ksf_FA_ProductImport | 1, _("View product imports")];
            $security_areas['SA_PRODUCT_IMPORT_MANAGE'] = [SS_ksf_FA_ProductImport | 2, _("Manage product imports")];
        }
    }

    function activate_extension($company, $check_only = true)
    {
        if (!$check_only) {
            $this->ensure_schema();
        }
        return true;
    }

    function deactivate_extension($company, $check_only = true)
    {
        return true;
    }

    function install_access()
    {
        $security_areas = [
            'SA_PRODUCT_IMPORT_VIEW'   => [SS_ksf_FA_ProductImport | 1, _("View product imports")],
            'SA_PRODUCT_IMPORT_MANAGE' => [SS_ksf_FA_ProductImport | 2, _("Manage product imports")],
        ];
        $security_sections = [
            SS_ksf_FA_ProductImport => _("Product Import"),
        ];
        return [$security_areas, $security_sections];
    }

    /**
     * Hook responder: return available import sources for consumption by
     * other modules (e.g. pricing module).
     *
     * @param array  &$data  Receives 'sources' array
     * @param array  $opts   Unused
     * @return bool True when data populated
     * @since 1.0.0
     */
    public function product_import_sources(&$data, $opts = null)
    {
        $db = $this->get_db();
        $prefix = $db->getTablePrefix();
        $rows = $db->query(
            "SELECT id, source_type, label, role, store_url, active
             FROM {$prefix}ksf_product_import_sources
             WHERE active = 1
             ORDER BY role, label"
        );
        $sources = [];
        foreach ($rows as $r) {
            $sources[] = [
                'id' => (int)$r['id'],
                'source_type' => (string)$r['source_type'],
                'label' => (string)$r['label'],
                'role' => (string)$r['role'],
                'store_url' => (string)$r['store_url'],
            ];
        }
        $data['sources'] = $sources;
        return true;
    }

    /**
     * Hook responder: return staged products awaiting match review.
     *
     * @param array  &$data  Receives 'staged' array
     * @param array  $opts   May include 'source_id', 'status', 'limit'
     * @return bool True when data populated
     * @since 1.0.0
     */
    public function product_import_staged(&$data, $opts = null)
    {
        $db = $this->get_db();
        $prefix = $db->getTablePrefix();
        $sql = "SELECT s.*, src.label AS source_label, src.role AS source_role
                FROM {$prefix}ksf_product_import_staging s
                JOIN {$prefix}ksf_product_import_sources src ON src.id = s.source_id
                WHERE 1=1";
        $params = [];
        if (!empty($opts['source_id'])) {
            $sql .= " AND s.source_id = :source_id";
            $params['source_id'] = $opts['source_id'];
        }
        if (!empty($opts['status'])) {
            $sql .= " AND s.status = :status";
            $params['status'] = $opts['status'];
        }
        $sql .= " ORDER BY s.created_ts DESC";
        if (!empty($opts['limit'])) {
            $sql .= " LIMIT :limit";
            $params['limit'] = (int)$opts['limit'];
        }
        $rows = $db->query($sql, $params);
        $data['staged'] = $rows;
        return true;
    }

    private function ensure_schema()
    {
        $sqlFile = dirname(__FILE__) . '/sql/01_ksf_product_import.sql';
        if (!file_exists($sqlFile)) {
            return;
        }
        $sql = file_get_contents($sqlFile);
        if ($sql === false || $sql === '') {
            return;
        }
        $statements = explode(';', $sql);
        foreach ($statements as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') {
                continue;
            }
            db_query($stmt, 'Could not execute ksf_FA_product_import schema statement');
        }
    }

    private function get_db()
    {
        static $db = null;
        if ($db === null) {
            $prefix = defined('TB_PREF') ? (string)TB_PREF : '0_';
            $db = new \Ksfraser\ModulesDAO\Db\FrontAccountingDbAdapter($prefix);
        }
        return $db;
    }
}

class product_import_app extends application
{
    function __construct()
    {
        parent::__construct("Product Import", _("Product Import"));

        $this->add_module(_("Setup"));

        $menu = new FAModuleMenu('modules/ksf_FA_product_import/index.php', 'tab', '');
        $menu->addItem('sources', _("&Sources"), MENU_MAINTENANCE)
             ->addItem('fetch', _("&Fetch"), MENU_ENTRY)
             ->addItem('match', _("&Match"), MENU_INQUIRY)
             ->addItem('prices', _("&Prices"), MENU_ENTRY)
             ->addItem('settings', _("&Settings"), MENU_ENTRY);

        $menu->registerWithApp($this, 'SA_PRODUCT_IMPORT_VIEW');

        $this->add_extensions();
    }
}
