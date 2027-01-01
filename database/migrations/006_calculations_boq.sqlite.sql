-- Test-only equivalent of BUNYAN phase 4 schema
INSERT OR IGNORE INTO permissions (slug, name, description) VALUES
('calculations.view', 'عرض الحسابات وBOQ', 'View engineering calculations, BOQ and 3D'),
('calculations.manage', 'إدارة الحسابات وBOQ', 'Run calculations and manage BOQ items');

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'administrator';

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('calculations.view', 'calculations.manage')
WHERE r.slug IN ('project_owner', 'engineer');

CREATE TABLE IF NOT EXISTS calculation_runs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    plan_id INTEGER NULL REFERENCES floor_plans(id) ON DELETE SET NULL,
    plan_version INTEGER NULL,
    assumptions TEXT NOT NULL,
    results TEXT NOT NULL,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_calc_runs_project ON calculation_runs(project_id);
CREATE INDEX IF NOT EXISTS idx_calc_runs_plan ON calculation_runs(plan_id);

CREATE TABLE IF NOT EXISTS boq_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    plan_id INTEGER NULL REFERENCES floor_plans(id) ON DELETE SET NULL,
    calculation_run_id INTEGER NULL REFERENCES calculation_runs(id) ON DELETE SET NULL,
    stage_id INTEGER NULL REFERENCES project_stages(id) ON DELETE SET NULL,
    material_id INTEGER NULL REFERENCES materials(id) ON DELETE SET NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'materials',
    name VARCHAR(190) NOT NULL,
    description VARCHAR(500) NULL,
    unit VARCHAR(40) NOT NULL DEFAULT '',
    quantity DECIMAL(18,3) NULL,
    unit_price DECIMAL(18,2) NULL,
    currency VARCHAR(3) NOT NULL,
    total_amount DECIMAL(18,2) NULL,
    exchange_rate_id INTEGER NULL REFERENCES exchange_rates(id) ON DELETE SET NULL,
    exchange_rate_snapshot DECIMAL(20,8) NULL,
    converted_amount DECIMAL(18,2) NULL,
    base_currency VARCHAR(3) NOT NULL,
    calculation_method VARCHAR(500) NULL,
    assumptions VARCHAR(1000) NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'manual',
    is_modified INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_boq_project ON boq_items(project_id);
CREATE INDEX IF NOT EXISTS idx_boq_plan ON boq_items(plan_id);
CREATE INDEX IF NOT EXISTS idx_boq_stage ON boq_items(stage_id);
