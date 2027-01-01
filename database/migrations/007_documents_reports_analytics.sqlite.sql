-- Test-only equivalent of BUNYAN phase 5 schema
INSERT OR IGNORE INTO permissions (slug, name, description) VALUES
('reports.view', 'عرض التقارير وتصديرها', 'View and export PDF and Excel reports'),
('analytics.view', 'عرض لوحة التحليلات', 'View analytics charts'),
('documents.view', 'عرض المستندات وتنزيلها', 'View and download project documents'),
('documents.manage', 'إدارة المستندات', 'Upload and delete project documents'),
('activity.view', 'عرض سجل العمليات', 'View the full activity log');

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'administrator';

INSERT OR IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.slug IN ('reports.view', 'analytics.view', 'documents.view', 'documents.manage')
WHERE r.slug IN ('project_owner', 'engineer');

CREATE TABLE IF NOT EXISTS project_documents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    uploaded_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'document',
    title VARCHAR(190) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(120) NOT NULL UNIQUE,
    extension VARCHAR(10) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    size_bytes INTEGER NOT NULL,
    sha256 CHAR(64) NOT NULL,
    notes VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_documents_project ON project_documents(project_id);
CREATE INDEX IF NOT EXISTS idx_documents_category ON project_documents(category);
CREATE INDEX IF NOT EXISTS idx_documents_created ON project_documents(created_at);
