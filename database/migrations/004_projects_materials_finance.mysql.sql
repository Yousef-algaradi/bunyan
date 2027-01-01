-- BUNYAN phase 2 projects materials and financial management for MySQL
ALTER TABLE projects
    ADD COLUMN description TEXT NULL,
    ADD COLUMN location VARCHAR(255) NULL,
    ADD COLUMN land_area DECIMAL(14,2) NULL,
    ADD COLUMN land_length DECIMAL(12,2) NULL,
    ADD COLUMN land_width DECIMAL(12,2) NULL,
    ADD COLUMN floors_count INT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN building_area DECIMAL(14,2) NULL,
    ADD COLUMN start_date DATE NULL,
    ADD COLUMN expected_end_date DATE NULL,
    ADD COLUMN budget_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
    ADD COLUMN base_currency ENUM('YER', 'SAR', 'USD') NOT NULL DEFAULT 'YER',
    ADD COLUMN assigned_engineer_id BIGINT UNSIGNED NULL,
    ADD COLUMN archived_at TIMESTAMP NULL DEFAULT NULL,
    ADD KEY idx_projects_engineer (assigned_engineer_id),
    ADD KEY idx_projects_currency (base_currency),
    ADD CONSTRAINT fk_projects_engineer FOREIGN KEY (assigned_engineer_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE TABLE IF NOT EXISTS buildings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_buildings_project (project_id),
    CONSTRAINT fk_buildings_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS floors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    building_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    floor_number INT NOT NULL DEFAULT 0,
    height DECIMAL(8,2) NOT NULL DEFAULT 3.20,
    area DECIMAL(14,2) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_floors_building_number (building_id, floor_number),
    KEY idx_floors_building (building_id),
    CONSTRAINT fk_floors_building FOREIGN KEY (building_id) REFERENCES buildings(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rooms (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    floor_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    length_m DECIMAL(10,2) NOT NULL,
    width_m DECIMAL(10,2) NOT NULL,
    height_m DECIMAL(8,2) NOT NULL DEFAULT 3.20,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_rooms_floor (floor_id),
    CONSTRAINT fk_rooms_floor FOREIGN KEY (floor_id) REFERENCES floors(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS material_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_material_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS suppliers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    phone VARCHAR(60) NULL,
    email VARCHAR(190) NULL,
    address VARCHAR(255) NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_suppliers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS materials (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NULL,
    name VARCHAR(190) NOT NULL,
    unit VARCHAR(60) NOT NULL,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_materials_name_unit (name, unit),
    KEY idx_materials_category (category_id),
    KEY idx_materials_active (is_active),
    CONSTRAINT fk_materials_category FOREIGN KEY (category_id) REFERENCES material_categories(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS material_prices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    material_id BIGINT UNSIGNED NOT NULL,
    supplier_id BIGINT UNSIGNED NULL,
    price DECIMAL(18,4) NOT NULL,
    currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    price_date DATE NOT NULL,
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_material_prices_material_date (material_id, price_date),
    KEY idx_material_prices_supplier (supplier_id),
    CONSTRAINT fk_material_prices_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_material_prices_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_material_prices_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exchange_rates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    from_currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    to_currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    rate DECIMAL(20,8) NOT NULL,
    effective_date DATE NOT NULL,
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exchange_rates_pair_date (from_currency, to_currency, effective_date),
    KEY idx_exchange_rates_lookup (from_currency, to_currency, effective_date),
    CONSTRAINT fk_exchange_rates_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS project_stages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    status ENUM('not_started', 'in_progress', 'completed', 'on_hold') NOT NULL DEFAULT 'not_started',
    budget_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
    currency ENUM('YER', 'SAR', 'USD') NOT NULL DEFAULT 'YER',
    exchange_rate_id BIGINT UNSIGNED NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_budget_amount DECIMAL(18,2) NULL,
    progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    start_date DATE NULL,
    end_date DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_project_stages_project (project_id, sort_order),
    KEY idx_project_stages_status (status),
    CONSTRAINT fk_project_stages_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_project_stages_rate FOREIGN KEY (exchange_rate_id) REFERENCES exchange_rates(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budgets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    exchange_rate_id BIGINT UNSIGNED NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_amount DECIMAL(18,2) NULL,
    base_currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_budgets_project (project_id),
    CONSTRAINT fk_budgets_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_budgets_rate FOREIGN KEY (exchange_rate_id) REFERENCES exchange_rates(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_budgets_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchases (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    stage_id BIGINT UNSIGNED NULL,
    supplier_id BIGINT UNSIGNED NULL,
    material_id BIGINT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    quantity DECIMAL(16,4) NOT NULL DEFAULT 1,
    unit_price DECIMAL(18,4) NOT NULL DEFAULT 0,
    total_amount DECIMAL(18,2) NOT NULL,
    currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    purchase_date DATE NOT NULL,
    exchange_rate_id BIGINT UNSIGNED NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_amount DECIMAL(18,2) NULL,
    base_currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_purchases_project_date (project_id, purchase_date),
    KEY idx_purchases_stage (stage_id),
    CONSTRAINT fk_purchases_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_purchases_stage FOREIGN KEY (stage_id) REFERENCES project_stages(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_purchases_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_purchases_rate FOREIGN KEY (exchange_rate_id) REFERENCES exchange_rates(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_purchases_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expenses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    stage_id BIGINT UNSIGNED NULL,
    budget_id BIGINT UNSIGNED NULL,
    purchase_id BIGINT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    category VARCHAR(120) NULL,
    amount DECIMAL(18,2) NOT NULL,
    currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    expense_date DATE NOT NULL,
    exchange_rate_id BIGINT UNSIGNED NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_amount DECIMAL(18,2) NULL,
    base_currency ENUM('YER', 'SAR', 'USD') NOT NULL,
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_expenses_project_date (project_id, expense_date),
    KEY idx_expenses_stage (stage_id),
    KEY idx_expenses_budget (budget_id),
    UNIQUE KEY uq_expenses_purchase (purchase_id),
    CONSTRAINT fk_expenses_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_expenses_stage FOREIGN KEY (stage_id) REFERENCES project_stages(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_expenses_budget FOREIGN KEY (budget_id) REFERENCES budgets(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_expenses_purchase FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_expenses_rate FOREIGN KEY (exchange_rate_id) REFERENCES exchange_rates(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_expenses_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (slug, name, description) VALUES
('materials.view', 'عرض المواد', 'View materials suppliers and prices'),
('materials.manage', 'إدارة المواد', 'Manage materials suppliers and prices'),
('finance.view', 'عرض المالية', 'View budgets expenses purchases and stages'),
('finance.manage', 'إدارة المالية', 'Manage budgets expenses purchases and stages'),
('exchange_rates.manage', 'إدارة أسعار الصرف', 'Manage manual exchange rates');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'administrator';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('materials.view', 'materials.manage', 'finance.view', 'finance.manage', 'exchange_rates.manage') WHERE r.slug = 'project_owner';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('materials.view', 'finance.view') WHERE r.slug = 'engineer';
