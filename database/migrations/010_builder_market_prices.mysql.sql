-- BUNYAN builder v3 «ابنِ بيتك»: building footprint + finish level on projects,
-- market price catalog with history and update-run audit (additive only).
-- Catalog seed rows are inserted from PHP (MarketPriceService::ensureSeeded)
-- so MySQL and SQLite share one documented seed source; this file is schema only.
-- Plain ALTER (no IF NOT EXISTS): Migrator applies each file exactly once,
-- same pattern as migrations 004 and 009.
ALTER TABLE projects
    ADD COLUMN building_length DECIMAL(8,2) NULL,
    ADD COLUMN building_width DECIMAL(8,2) NULL,
    ADD COLUMN finish_level VARCHAR(20) NOT NULL DEFAULT 'medium';

CREATE TABLE IF NOT EXISTS market_catalog_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_key VARCHAR(80) NOT NULL,
    category VARCHAR(40) NOT NULL DEFAULT 'materials',
    title_ar VARCHAR(190) NOT NULL,
    unit_ar VARCHAR(60) NOT NULL,
    price DECIMAL(14,2) NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'YER',
    region VARCHAR(80) NOT NULL DEFAULT 'صنعاء',
    source_name VARCHAR(190) NULL,
    source_url VARCHAR(500) NULL,
    price_date DATE NULL,
    note TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_market_catalog_item_key (item_key),
    KEY idx_market_catalog_category_active (category, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS market_price_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_key VARCHAR(80) NOT NULL,
    old_price DECIMAL(14,2) NULL,
    new_price DECIMAL(14,2) NOT NULL,
    source_name VARCHAR(190) NULL,
    source_url VARCHAR(500) NULL,
    price_date DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_market_price_history_item (item_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS price_update_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_key VARCHAR(80) NOT NULL,
    status VARCHAR(20) NOT NULL,
    message TEXT NULL,
    items_updated INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_price_update_runs_source (source_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
