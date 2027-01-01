-- BUNYAN phase 3: 2D floor plans with versioned JSON (meters)
INSERT IGNORE INTO permissions (slug, name, description) VALUES
('plans.view', 'عرض المخططات', 'View 2D floor plans'),
('plans.manage', 'إدارة المخططات', 'Create, edit, save and restore 2D floor plans');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'administrator';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug IN ('plans.view', 'plans.manage')
WHERE r.slug IN ('project_owner', 'engineer');

CREATE TABLE IF NOT EXISTS floor_plans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    floor_id BIGINT UNSIGNED NULL,
    name VARCHAR(190) NOT NULL,
    schema_version INT NOT NULL DEFAULT 1,
    current_version INT NOT NULL DEFAULT 0,
    plan_data JSON NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_floor_plans_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_floor_plans_floor FOREIGN KEY (floor_id) REFERENCES floors(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_floor_plans_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX idx_floor_plans_project (project_id),
    INDEX idx_floor_plans_floor (floor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS floor_plan_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plan_id BIGINT UNSIGNED NOT NULL,
    version_number INT NOT NULL,
    plan_data JSON NOT NULL,
    note VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_plan_versions_plan FOREIGN KEY (plan_id) REFERENCES floor_plans(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_plan_versions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    UNIQUE KEY uq_plan_version (plan_id, version_number),
    INDEX idx_plan_versions_plan (plan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
