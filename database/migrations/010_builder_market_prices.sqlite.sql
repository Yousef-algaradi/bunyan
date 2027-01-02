-- Test-only equivalent of BUNYAN builder v3 market prices schema (additive only).
-- Catalog seed rows are inserted from PHP (MarketPriceService::ensureSeeded).
ALTER TABLE projects ADD COLUMN building_length DECIMAL(8,2) NULL;
ALTER TABLE projects ADD COLUMN building_width DECIMAL(8,2) NULL;
ALTER TABLE projects ADD COLUMN finish_level VARCHAR(20) NOT NULL DEFAULT 'medium';

CREATE TABLE IF NOT EXISTS market_catalog_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    item_key VARCHAR(80) NOT NULL UNIQUE,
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
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_market_catalog_category_active ON market_catalog_items(category, is_active);

CREATE TABLE IF NOT EXISTS market_price_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    item_key VARCHAR(80) NOT NULL,
    old_price DECIMAL(14,2) NULL,
    new_price DECIMAL(14,2) NOT NULL,
    source_name VARCHAR(190) NULL,
    source_url VARCHAR(500) NULL,
    price_date DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_market_price_history_item ON market_price_history(item_key, created_at);

CREATE TABLE IF NOT EXISTS price_update_runs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    source_key VARCHAR(80) NOT NULL,
    status VARCHAR(20) NOT NULL,
    message TEXT NULL,
    items_updated INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_price_update_runs_source ON price_update_runs(source_key, created_at);
