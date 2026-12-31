<?php
/**
 * PiFetchController — run fetches from configured import sources.
 */

class PiFetchController
{
    public function run(): void
    {
        global $path_to_root;

        $sourceDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportSourceDao();
        $stagingDao = new \Ksfraser\FA_ProductImport\Repository\ProductImportStagingDao();

        $msg = '';
        $fetchResult = null;

        // Run a fetch for one source
        if (isset($_POST['pi_fetch_source'])) {
            check_token();
            $sourceId = (int)($_POST['source_id'] ?? 0);
            $page = (int)($_POST['page'] ?? 1);
            $perPage = (int)($_POST['per_page'] ?? 50);
            $since = $_POST['since'] ?? null;

            $source = $sourceDao->getById($sourceId);
            if ($source === null) {
                display_error(_('Source not found.'));
            } else {
                $result = $this->fetchSource($source, $page, $perPage, $since, $sourceDao, $stagingDao);
                $fetchResult = $result;

                if ($result['success']) {
                    pi_log('info', 'Fetch completed', [
                        'source_id' => $sourceId,
                        'source_label' => $source['label'],
                        'products_fetched' => count($result['products']),
                        'new_staged' => $result['inserted'],
                    ]);
                    display_notification(_('Fetched ') . count($result['products']) . _(' products; ') . $result['inserted'] . _(' new staged.'));
                } else {
                    pi_log('error', 'Fetch failed', [
                        'source_id' => $sourceId,
                        'error' => $result['error'],
                    ]);
                    display_error(_('Fetch failed: ') . $result['error']);
                }
            }
        }

        // Load sources for the dropdown
        $sources = $sourceDao->getAll();

        // Recent fetch activity
        $recent = array_slice($sources, 0, 10);

        page(_('Fetch Products'), false, false, '', '');

        display_heading(_('Fetch from Source'));

        // Auth status
        $authCount = 0;
        $totalSources = count($sources);
        foreach ($sources as $s) {
            $auth = $this->checkSourceAuth($s);
            if ($auth) {
                $authCount++;
            }
        }
        if ($totalSources > 0) {
            display_note(_('Sources configured: ') . $totalSources . ', ' . _('authenticated: ') . $authCount . '. '
                . _('Sources without credentials cannot be fetched automatically.'));
        }

        // Fetch form
        start_form();
        start_table(TABLESTYLE);
        table_section_title(_('Run Fetch'));

        echo "<tr><td class='label'>" . _('Source:') . "</td><td>";
        echo '<select name="source_id">';
        foreach ($sources as $s) {
            echo "<option value='{$s['id']}'>{$s['label']} (" . ucfirst((string)$s['source_type']) . ")</option>";
        }
        echo '</select></td></tr>';

        echo "<tr><td class='label'>" . _('Page:') . "</td><td>";
        echo '<input type="number" name="page" value="1" min="1" size="5">';
        echo '</td></tr>';

        echo "<tr><td class='label'>" . _('Per page:') . "</td><td>";
        echo '<input type="number" name="per_page" value="50" min="1" max="250" size="5">';
        echo '</td></tr>';

        echo "<tr><td class='label'>" . _('Updated after (ISO-8601):') . "</td><td>";
        echo '<input type="text" name="since" value="" size="25">';
        echo '<span style="color:#999;font-size:11px;"> ' . _('Optional. Only fetch products changed after this timestamp.') . '</span>';
        echo '</td></tr>';

        end_table(1);
        br();

        submit_center_first('pi_fetch_source', _('Fetch Now'));
        end_form();

        // Fetch results
        if ($fetchResult !== null) {
            br(2);
            start_table(TABLESTYLE);
            table_section_title(_('Fetch Result'));

            if ($fetchResult['success']) {
                display_notification(_('Fetch succeeded.'));
                label_row(_('Source:'), $fetchResult['source_label']);
                label_row(_('Products fetched:'), (string)count($fetchResult['products']));
                label_row(_('New staged:'), (string)$fetchResult['inserted']);
                label_row(_('Updated:'), (string)$fetchResult['updated']);
                label_row(_('Skipped:'), (string)$fetchResult['skipped']);
                if (!empty($fetchResult['errors'])) {
                    label_row(_('Errors:'), implode('<br>', array_map('htmlspecialchars', $fetchResult['errors'])));
                }
            } else {
                display_error(_('Fetch failed: ') . $fetchResult['error']);
            }
            end_table(1);
        }

        // Staged products summary
        br(2);
        start_table(TABLESTYLE);
        table_section_title(_('Staged Products Summary'));

        $summary = $stagingDao->getSummaryByStatus();

        if (empty($summary)) {
            echo "<tr><td colspan='4'>" . _('No staged products yet. Run a fetch above.') . "</td></tr>";
        } else {
            $th = [_('Source'), _('Role'), _('Status'), _('Count')];
            table_header($th);
            $k = 0;
            foreach ($summary as $row) {
                alt_table_row_color($k);
                label_cell(htmlspecialchars((string)$row['source']));
                label_cell(ucfirst((string)$row['role']));
                label_cell(ucfirst((string)$row['status']));
                label_cell((int)$row['cnt']);
                end_row();
                $k = 1 - $k;
            }
        }
        end_table(1);

        page_end();
    }

    /**
     * Fetch products from one source and stage them.
     *
     * @param array $source Source row from DAO
     * @param int $page Page number
     * @param int $perPage Items per page
     * @param string|null $since ISO-8601 timestamp
     * @param \Ksfraser\FA_ProductImport\Repository\ProductImportSourceDao $sourceDao
     * @param \Ksfraser\FA_ProductImport\Repository\ProductImportStagingDao $stagingDao
     * @return array ['success'=>bool, 'products'=>array, 'inserted'=>int, 'updated'=>int, 'skipped'=>int, 'error'=>string|null, 'source_label'=>string]
     */
    private function fetchSource(array $source, int $page, int $perPage, ?string $since, $sourceDao, $stagingDao): array
    {
        $result = [
            'success' => false,
            'products' => [],
            'inserted' => 0,
            'updated' => 0,
            'skipped' => 0,
            'error' => null,
            'source_label' => (string)$source['label'],
        ];

        $sourceType = (string)$source['source_type'];
        $storeUrl = (string)$source['store_url'];
        $apiKey = (string)($source['api_key'] ?? '');
        $apiSecret = (string)($source['api_secret'] ?? '');
        $useBearer = (int)($source['use_bearer'] ?? 0) === 1;

        // Build the client
        $client = null;
        switch ($sourceType) {
            case 'woocommerce':
                $client = new \Ksfraser\ProductCatalog\Client\WooCommerceClient($storeUrl, $apiKey, $apiSecret);
                break;
            case 'shopify':
                $client = new \Ksfraser\ProductCatalog\Client\ShopifyClient($storeUrl, $apiKey, $apiSecret, $useBearer);
                break;
            case 'weebly':
                $client = new \Ksfraser\ProductCatalog\Client\WeeblyClient($storeUrl);
                break;
            default:
                $result['error'] = 'Unknown source type: ' . $sourceType;
                return $result;
        }

        if (!$client->isAuthenticated()) {
            $result['error'] = 'Source not authenticated — configure API credentials.';
            return $result;
        }

        // Fetch
        $fetchResult = $client->fetchProducts($page, $perPage, $since);
        if (!$fetchResult->success) {
            $result['error'] = $fetchResult->error ?? 'Unknown fetch error';
            // Record error
            $sourceDao->updateLastError((int)$source['id'], $result['error']);
            return $result;
        }

        // Stage each product
        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($fetchResult->products as $product) {
            try {
                // Check if already staged (by source + external id)
                $existing = $stagingDao->getBySourceAndExternalId(
                    (int)$source['id'],
                    $product->source_product_id,
                    null
                );

                $rawJson = json_encode($product->raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $variantId = null;
                if (!empty($product->variants)) {
                    // If there are variants, we stage the parent plus each variant
                    // For now, stage the parent with the first variant's data
                    $firstVariant = reset($product->variants);
                    $variantId = $firstVariant['source_variant_id'] ?? null;
                    if ($variantId !== null) {
                        $existing = $stagingDao->getBySourceAndExternalId(
                            (int)$source['id'],
                            $product->source_product_id,
                            $variantId
                        );
                    }
                }

                $data = [
                    'source_id' => (int)$source['id'],
                    'source_product_id' => $product->source_product_id,
                    'source_variant_id' => $variantId,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'description' => $product->description,
                    'retail_price' => $product->retail_price,
                    'wholesale_price' => $product->wholesale_price,
                    'currency' => $product->currency,
                    'category' => $product->category,
                    'raw_json' => $rawJson,
                    'source_updated_at' => date('Y-m-d H:i:s'),
                ];

                if (!empty($existing)) {
                    // Update existing
                    $existingId = (int)$existing[0]['id'];
                    $stagingDao->update($existingId, $data);
                    $updated++;
                } else {
                    // Insert new
                    $data['status'] = 'staged';
                    $stagingDao->create($data);
                    $inserted++;
                }
            } catch (\Throwable $e) {
                $errors[] = $product->name . ': ' . $e->getMessage();
                $skipped++;
            }
        }

        // Update source metadata
        $sourceDao->markFetched((int)$source['id']);

        pi_log('info', 'Fetch staged products', [
            'source_id' => (int)$source['id'],
            'source_label' => $source['label'],
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);

        $result['success'] = true;
        $result['products'] = $fetchResult->products;
        $result['inserted'] = $inserted;
        $result['updated'] = $updated;
        $result['skipped'] = $skipped;
        $result['errors'] = $errors;
        return $result;
    }

    /**
     * Check whether a source client can be authenticated.
     */
    private function checkSourceAuth(array $source): bool
    {
        $sourceType = (string)$source['source_type'];
        $storeUrl = (string)$source['store_url'];
        $apiKey = (string)($source['api_key'] ?? '');
        $apiSecret = (string)($source['api_secret'] ?? '');
        $useBearer = (int)($source['use_bearer'] ?? 0) === 1;

        switch ($sourceType) {
            case 'woocommerce':
                $client = new \Ksfraser\ProductCatalog\Client\WooCommerceClient($storeUrl, $apiKey, $apiSecret);
                break;
            case 'shopify':
                $client = new \Ksfraser\ProductCatalog\Client\ShopifyClient($storeUrl, $apiKey, $apiSecret, $useBearer);
                break;
            case 'weebly':
                $client = new \Ksfraser\ProductCatalog\Client\WeeblyClient($storeUrl);
                break;
            default:
                return false;
        }
        return $client->isAuthenticated();
    }
}
