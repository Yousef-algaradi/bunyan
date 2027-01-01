-- BUNYAN phase 5 documents, reports and analytics permissions for MySQL
INSERT IGNORE INTO permissions (slug, name, description) VALUES
('reports.view', 'عرض التقارير وتصديرها', 'View and export PDF and Excel reports'),
('analytics.view', 'عرض لوحة التحليلات', 'View analytics charts'),
('documents.view', 'عرض المستندات وتنزيلها', 'View and download project documents'),
('documents.manage', 'إدارة المستندات', 'Upload and delete project documents'),
('activity.view', 'عرض سجل العمليات', 'View the full activity log');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'administrator';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.slug IN ('reports.view', 'analytics.view', 'documents.view', 'documents.manage')
WHERE r.slug IN ('project_owner', 'engineer');

CREATE TABLE IF NOT EXISTS project_documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    uploaded_by BIGINT UNSIGNED NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'document',
    title VARCHAR(190) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(120) NOT NULL,
    extension VARCHAR(10) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    notes VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_documents_stored_name (stored_name),
    KEY idx_documents_project (project_id),
    KEY idx_documents_category (category),
    KEY idx_documents_created (created_at),
    CONSTRAINT fk_documents_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_documents_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
