-- Test-only equivalent of BUNYAN phase 3 schema
INSERT OR IGNORE INTO permissions (slug, name, description) VALUES
('plans.view', 'عرض المخططات', 'View 2D floor plans'),
('plans.manage', 'إدارة المخططات', 'Create, edit, save and restore 2D floor plans');

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'administrator';

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('plans.view', 'plans.manage')
WHERE r.slug IN ('project_owner', 'engineer');

CREATE TABLE IF NOT EXISTS floor_plans (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    floor_id INTEGER NULL REFERENCES floors(id) ON DELETE SET NULL,
    name VARCHAR(190) NOT NULL,
    schema_version INTEGER NOT NULL DEFAULT 1,
    current_version INTEGER NOT NULL DEFAULT 0,
    plan_data TEXT NOT NULL,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_floor_plans_project ON floor_plans(project_id);
CREATE INDEX IF NOT EXISTS idx_floor_plans_floor ON floor_plans(floor_id);

CREATE TABLE IF NOT EXISTS floor_plan_versions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    plan_id INTEGER NOT NULL REFERENCES floor_plans(id) ON DELETE CASCADE,
    version_number INTEGER NOT NULL,
    plan_data TEXT NOT NULL,
    note VARCHAR(255) NULL,
    created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (plan_id, version_number)
);
CREATE INDEX IF NOT EXISTS idx_plan_versions_plan ON floor_plan_versions(plan_id);
