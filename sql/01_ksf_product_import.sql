CREATE TABLE IF NOT EXISTS `0_ksf_product_import_sources` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `source_type` VARCHAR(32) NOT NULL COMMENT 'shopify|woocommerce|weebly',
  `label` VARCHAR(128) NOT NULL COMMENT 'Human-readable source name',
  `role` ENUM('supplier','competitor') NOT NULL DEFAULT 'competitor' COMMENT 'supplier = we buy from them, competitor = we price against them',
  `store_url` VARCHAR(255) NOT NULL COMMENT 'Store / site URL',
  `api_key` VARCHAR(255) NULL DEFAULT NULL COMMENT 'API key / consumer key',
  `api_secret` VARCHAR(255) NULL DEFAULT NULL COMMENT 'API secret / consumer secret / access token',
  `use_bearer` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Shopify: use Bearer token auth',
  `username` VARCHAR(128) NULL DEFAULT NULL COMMENT 'Login username for sites requiring auth',
  `password_enc` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Encrypted login password',
  `last_fetch` TIMESTAMP NULL DEFAULT NULL COMMENT 'Last successful fetch timestamp',
  `last_error` TEXT NULL DEFAULT NULL COMMENT 'Last error message',
  `fetch_count` INT(11) NOT NULL DEFAULT 0 COMMENT 'Number of successful fetches',
  `active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Whether this source is active',
  `created_ts` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_ts` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_source_type` (`source_type`),
  KEY `idx_role` (`role`),
  KEY `idx_active` (`active`)
);

CREATE TABLE IF NOT EXISTS `0_ksf_product_import_staging` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `source_id` INT(11) NOT NULL COMMENT 'FK to 0_ksf_product_import_sources.id',
  `source_product_id` VARCHAR(128) NOT NULL COMMENT 'Product ID in source system',
  `source_variant_id` VARCHAR(128) NULL DEFAULT NULL COMMENT 'Variant ID if this row is a variant',
  `name` VARCHAR(255) NOT NULL COMMENT 'Product name',
  `sku` VARCHAR(128) NULL DEFAULT NULL COMMENT 'Product SKU',
  `description` TEXT NULL DEFAULT NULL COMMENT 'Product description',
  `retail_price` DECIMAL(15,4) NULL DEFAULT NULL COMMENT 'Retail price from source',
  `wholesale_price` DECIMAL(15,4) NULL DEFAULT NULL COMMENT 'Wholesale price from source (login-required)',
  `currency` VARCHAR(8) NOT NULL DEFAULT 'CAD' COMMENT 'Currency code',
  `category` VARCHAR(128) NULL DEFAULT NULL COMMENT 'Source category',
  `raw_json` LONGTEXT NOT NULL COMMENT 'Full source payload as JSON',
  `status` ENUM('staged','matched','rejected','processed') NOT NULL DEFAULT 'staged',
  `match_confidence` DECIMAL(5,4) NULL DEFAULT NULL COMMENT 'Auto-match confidence score',
  `matched_stock_id` VARCHAR(64) NULL DEFAULT NULL COMMENT 'FA stock_id this was matched to',
  `matched_manually` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Whether match was user-confirmed',
  `source_updated_at` DATETIME NULL DEFAULT NULL COMMENT 'Last update timestamp from source',
  `created_ts` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_ts` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_source_product` (`source_id`, `source_product_id`, `source_variant_id`),
  KEY `idx_source` (`source_id`),
  KEY `idx_status` (`status`),
  KEY `idx_sku` (`sku`),
  KEY `idx_matched_stock` (`matched_stock_id`),
  KEY `idx_source_updated` (`source_updated_at`)
);

CREATE TABLE IF NOT EXISTS `0_ksf_product_import_matches` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `staging_id` INT(11) NOT NULL COMMENT 'FK to 0_ksf_product_import_staging.id',
  `stock_id` VARCHAR(64) NOT NULL COMMENT 'FA stock_id matched',
  `match_type` ENUM('exact','similar','manual') NOT NULL DEFAULT 'manual' COMMENT 'How the match was determined',
  `match_confidence` DECIMAL(5,4) NULL DEFAULT NULL COMMENT 'Confidence score for auto-matches',
  `matched_by` VARCHAR(32) NULL DEFAULT NULL COMMENT 'User who confirmed the match',
  `matched_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_staging_stock` (`staging_id`, `stock_id`),
  KEY `idx_staging` (`staging_id`),
  KEY `idx_stock` (`stock_id`)
);

CREATE TABLE IF NOT EXISTS `0_ksf_product_import_price_assignments` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `match_id` INT(11) NOT NULL COMMENT 'FK to 0_ksf_product_import_matches.id',
  `sales_type_id` INT(11) NOT NULL COMMENT 'FA sales_type_id (price book)',
  `curr_abrev` CHAR(3) NOT NULL DEFAULT 'CAD' COMMENT 'Currency',
  `price_source` ENUM('retail','wholesale','calculated') NOT NULL DEFAULT 'retail' COMMENT 'Which source price was used',
  `price` DECIMAL(15,4) NOT NULL COMMENT 'Final price to write',
  `markup_pct` DECIMAL(6,4) NULL DEFAULT NULL COMMENT 'Markup % applied over source price',
  `strategy` ENUM('fixed','competitor_top','competitor_middle','competitor_bottom','competitor_average') NULL DEFAULT NULL COMMENT 'Pricing strategy for competitor sources',
  `active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Whether this price is active',
  `created_ts` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_ts` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_match_sales_type` (`match_id`, `sales_type_id`, `curr_abrev`),
  KEY `idx_match` (`match_id`),
  KEY `idx_sales_type` (`sales_type_id`),
  KEY `idx_active` (`active`)
);

CREATE TABLE IF NOT EXISTS `0_ksf_product_import_prefs` (
  `pref_key` VARCHAR(64) NOT NULL,
  `pref_value` TEXT NOT NULL,
  `updated_ts` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`pref_key`)
);
