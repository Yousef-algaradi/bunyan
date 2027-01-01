-- BUNYAN phase 4: engineering calculations, BOQ and 3D (from saved plan JSON)
INSERT IGNORE INTO permissions (slug, name, description) VALUES
('calculations.view', 'عرض الحسابات وBOQ', 'View engineering calculations, BOQ and 3D'),
('calculations.manage', 'إدارة الحسابات وBOQ', 'Run calculations and manage BOQ items');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'administrator';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('calculations.view', 'calculations.manage')
WHERE r.slug IN ('project_owner', 'engineer');

CREATE TABLE IF NOT EXISTS calculation_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NULL,
    plan_version INT NULL,
    assumptions JSON NOT NULL,
    results JSON NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_calc_runs_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_calc_runs_plan FOREIGN KEY (plan_id) REFERENCES floor_plans(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_calc_runs_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX idx_calc_runs_project (project_id),
    INDEX idx_calc_runs_plan (plan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS boq_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NULL,
    calculation_run_id BIGINT UNSIGNED NULL,
    stage_id BIGINT UNSIGNED NULL,
    material_id BIGINT UNSIGNED NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'materials',
    name VARCHAR(190) NOT NULL,
    description VARCHAR(500) NULL,
    unit VARCHAR(40) NOT NULL DEFAULT '',
    quantity DECIMAL(18,3) NULL,
    unit_price DECIMAL(18,2) NULL,
    currency VARCHAR(3) NOT NULL,
    total_amount DECIMAL(18,2) NULL,
    exchange_rate_id BIGINT UNSIGNED NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_amount DECIMAL(18,2) NULL,
    base_currency VARCHAR(3) NOT NULL,
    calculation_method VARCHAR(500) NULL,
    assumptions VARCHAR(1000) NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'manual',
    is_modified TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_boq_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_boq_plan FOREIGN KEY (plan_id) REFERENCES floor_plans(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_boq_run FOREIGN KEY (calculation_run_id) REFERENCES calculation_runs(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_boq_stage FOREIGN KEY (stage_id) REFERENCES project_stages(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_boq_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_boq_rate FOREIGN KEY (exchange_rate_id) REFERENCES exchange_rates(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_boq_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX idx_boq_project (project_id),
    INDEX idx_boq_plan (plan_id),
    INDEX idx_boq_stage (stage_id),
    INDEX idx_boq_source (source, is_modified)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
