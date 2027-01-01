-- Test-only equivalent of BUNYAN phase 2 schema
ALTER TABLE projects ADD COLUMN description TEXT NULL;
ALTER TABLE projects ADD COLUMN location VARCHAR(255) NULL;
ALTER TABLE projects ADD COLUMN land_area DECIMAL(14,2) NULL;
ALTER TABLE projects ADD COLUMN land_length DECIMAL(12,2) NULL;
ALTER TABLE projects ADD COLUMN land_width DECIMAL(12,2) NULL;
ALTER TABLE projects ADD COLUMN floors_count INTEGER NOT NULL DEFAULT 1;
ALTER TABLE projects ADD COLUMN building_area DECIMAL(14,2) NULL;
ALTER TABLE projects ADD COLUMN start_date DATE NULL;
ALTER TABLE projects ADD COLUMN expected_end_date DATE NULL;
ALTER TABLE projects ADD COLUMN budget_amount DECIMAL(18,2) NOT NULL DEFAULT 0;
ALTER TABLE projects ADD COLUMN base_currency VARCHAR(3) NOT NULL DEFAULT 'YER';
ALTER TABLE projects ADD COLUMN assigned_engineer_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL;
ALTER TABLE projects ADD COLUMN archived_at TIMESTAMP NULL DEFAULT NULL;
CREATE INDEX IF NOT EXISTS idx_projects_engineer ON projects(assigned_engineer_id);

CREATE TABLE IF NOT EXISTS buildings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    name VARCHAR(190) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_buildings_project ON buildings(project_id);

CREATE TABLE IF NOT EXISTS floors (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    building_id INTEGER NOT NULL REFERENCES buildings(id) ON DELETE CASCADE,
    name VARCHAR(190) NOT NULL,
    floor_number INTEGER NOT NULL DEFAULT 0,
    height DECIMAL(8,2) NOT NULL DEFAULT 3.20,
    area DECIMAL(14,2) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (building_id, floor_number)
);

CREATE TABLE IF NOT EXISTS rooms (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    floor_id INTEGER NOT NULL REFERENCES floors(id) ON DELETE CASCADE,
    name VARCHAR(190) NOT NULL,
    length_m DECIMAL(10,2) NOT NULL,
    width_m DECIMAL(10,2) NOT NULL,
    height_m DECIMAL(8,2) NOT NULL DEFAULT 3.20,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_rooms_floor ON rooms(floor_id);

CREATE TABLE IF NOT EXISTS material_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name VARCHAR(160) NOT NULL UNIQUE,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS suppliers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name VARCHAR(190) NOT NULL UNIQUE,
    phone VARCHAR(60) NULL,
    email VARCHAR(190) NULL,
    address VARCHAR(255) NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS materials (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NULL REFERENCES material_categories(id) ON DELETE SET NULL,
    name VARCHAR(190) NOT NULL,
    unit VARCHAR(60) NOT NULL,
    description TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (name, unit)
);

CREATE TABLE IF NOT EXISTS material_prices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    material_id INTEGER NOT NULL REFERENCES materials(id) ON DELETE CASCADE,
    supplier_id INTEGER NULL REFERENCES suppliers(id) ON DELETE SET NULL,
    price DECIMAL(18,4) NOT NULL,
    currency VARCHAR(3) NOT NULL,
    price_date DATE NOT NULL,
    notes VARCHAR(255) NULL,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_material_prices_material_date ON material_prices(material_id, price_date);

CREATE TABLE IF NOT EXISTS exchange_rates (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    from_currency VARCHAR(3) NOT NULL,
    to_currency VARCHAR(3) NOT NULL,
    rate DECIMAL(20,8) NOT NULL,
    effective_date DATE NOT NULL,
    notes VARCHAR(255) NULL,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (from_currency, to_currency, effective_date)
);

CREATE TABLE IF NOT EXISTS project_stages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    name VARCHAR(190) NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'not_started',
    budget_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
    currency VARCHAR(3) NOT NULL DEFAULT 'YER',
    exchange_rate_id INTEGER NULL REFERENCES exchange_rates(id) ON DELETE SET NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_budget_amount DECIMAL(18,2) NULL,
    progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    start_date DATE NULL,
    end_date DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_project_stages_project ON project_stages(project_id, sort_order);

CREATE TABLE IF NOT EXISTS budgets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    name VARCHAR(190) NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    currency VARCHAR(3) NOT NULL,
    exchange_rate_id INTEGER NULL REFERENCES exchange_rates(id) ON DELETE SET NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_amount DECIMAL(18,2) NULL,
    base_currency VARCHAR(3) NOT NULL,
    notes TEXT NULL,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS purchases (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    stage_id INTEGER NULL REFERENCES project_stages(id) ON DELETE SET NULL,
    supplier_id INTEGER NULL REFERENCES suppliers(id) ON DELETE SET NULL,
    material_id INTEGER NULL REFERENCES materials(id) ON DELETE SET NULL,
    title VARCHAR(255) NOT NULL,
    quantity DECIMAL(16,4) NOT NULL DEFAULT 1,
    unit_price DECIMAL(18,4) NOT NULL DEFAULT 0,
    total_amount DECIMAL(18,2) NOT NULL,
    currency VARCHAR(3) NOT NULL,
    purchase_date DATE NOT NULL,
    exchange_rate_id INTEGER NULL REFERENCES exchange_rates(id) ON DELETE SET NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_amount DECIMAL(18,2) NULL,
    base_currency VARCHAR(3) NOT NULL,
    notes TEXT NULL,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS expenses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    stage_id INTEGER NULL REFERENCES project_stages(id) ON DELETE SET NULL,
    budget_id INTEGER NULL REFERENCES budgets(id) ON DELETE SET NULL,
    purchase_id INTEGER NULL UNIQUE REFERENCES purchases(id) ON DELETE CASCADE,
    title VARCHAR(255) NOT NULL,
    category VARCHAR(120) NULL,
    amount DECIMAL(18,2) NOT NULL,
    currency VARCHAR(3) NOT NULL,
    expense_date DATE NOT NULL,
    exchange_rate_id INTEGER NULL REFERENCES exchange_rates(id) ON DELETE SET NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_amount DECIMAL(18,2) NULL,
    base_currency VARCHAR(3) NOT NULL,
    notes TEXT NULL,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_expenses_project_date ON expenses(project_id, expense_date);

INSERT OR IGNORE INTO permissions (slug, name, description) VALUES
('materials.view', 'عرض المواد', 'View materials suppliers and prices'),
('materials.manage', 'إدارة المواد', 'Manage materials suppliers and prices'),
('finance.view', 'عرض المالية', 'View budgets expenses purchases and stages'),
('finance.manage', 'إدارة المالية', 'Manage budgets expenses purchases and stages'),
('exchange_rates.manage', 'إدارة أسعار الصرف', 'Manage manual exchange rates');

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'administrator';

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('materials.view', 'materials.manage', 'finance.view', 'finance.manage', 'exchange_rates.manage') WHERE r.slug = 'project_owner';

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('materials.view', 'finance.view') WHERE r.slug = 'engineer';
