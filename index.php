<?php
/**
 * ksf_FA_product_import — single front controller (entry point for all UI).
 *
 * Routes ?tab=sources|fetch|match|prices|settings to SRP controller classes
 * under src/Ksfraser/FA_ProductImport/Controller/. Security area is resolved
 * centrally here so there is one place to keep access levels up to date.
 * Subdirectories are protected by .htaccess so no page file can be reached
 * directly.
 *
 * @package ksf_FA_product_import
 */

declare(strict_types=1);

$path_to_root = '../..';

include_once $path_to_root . '/includes/session.inc';
include_once $path_to_root . '/includes/ui.inc';

require_once __DIR__ . '/includes/db.inc';

$controllerDir = __DIR__ . '/src/Ksfraser/FA_ProductImport/Controller';

$tab = isset($_GET['tab']) ? (string) $_GET['tab'] : 'sources';

// One place for all access levels.
$securityMap = [
    'sources' => 'SA_PRODUCT_IMPORT_MANAGE',
    'fetch'   => 'SA_PRODUCT_IMPORT_MANAGE',
    'match'   => 'SA_PRODUCT_IMPORT_VIEW',
    'prices'  => 'SA_PRODUCT_IMPORT_MANAGE',
    'settings'=> 'SA_PRODUCT_IMPORT_MANAGE',
];

$page_security = isset($securityMap[$tab]) ? $securityMap[$tab] : 'SA_PRODUCT_IMPORT_VIEW';

page(_('Product Import'), false, false, '', '');

$controllerClass = 'Pi' . ucfirst($tab) . 'Controller';
$controllerFile  = $controllerDir . '/' . $controllerClass . '.php';

if (is_file($controllerFile)) {
    require_once $controllerFile;
    if (class_exists($controllerClass)) {
        $controller = new $controllerClass();
        $controller->run();
    } else {
        display_error(_('Controller class not found: ') . htmlspecialchars($controllerClass));
    }
} else {
    display_error(_('Unknown tab: ') . htmlspecialchars($tab));
}

page_end();
