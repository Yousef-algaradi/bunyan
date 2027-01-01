-- Test-only equivalent of BUNYAN journey expansion schema (additive only)
CREATE TABLE IF NOT EXISTS project_needs (
    project_id INTEGER NOT NULL PRIMARY KEY REFERENCES projects(id) ON DELETE CASCADE,
    bedrooms INTEGER NOT NULL DEFAULT 3,
    majlis INTEGER NOT NULL DEFAULT 1,
    living_rooms INTEGER NOT NULL DEFAULT 1,
    kitchens INTEGER NOT NULL DEFAULT 1,
    bathrooms INTEGER NOT NULL DEFAULT 2,
    parking INTEGER NOT NULL DEFAULT 0,
    preferences TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS journey_progress (
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    stage_key VARCHAR(40) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    completed_at TIMESTAMP NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (project_id, stage_key)
);

CREATE TABLE IF NOT EXISTS design_customizations (
    project_id INTEGER NOT NULL PRIMARY KEY REFERENCES projects(id) ON DELETE CASCADE,
    palette_key VARCHAR(40) NOT NULL DEFAULT 'bunyan',
    interior_wall_color VARCHAR(7) NOT NULL DEFAULT '#F3EFE6',
    exterior_wall_color VARCHAR(7) NOT NULL DEFAULT '#E8DFCE',
    floor_material VARCHAR(40) NOT NULL DEFAULT 'wood_light',
    finish_style VARCHAR(40) NOT NULL DEFAULT 'modern',
    furniture_style VARCHAR(40) NOT NULL DEFAULT 'modern',
    door_style VARCHAR(40) NOT NULL DEFAULT 'wood',
    window_style VARCHAR(40) NOT NULL DEFAULT 'dark_frame',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS assistant_actions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
    suggestion_key VARCHAR(80) NOT NULL,
    action VARCHAR(20) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (project_id, suggestion_key, action)
);
CREATE INDEX IF NOT EXISTS idx_assistant_actions_project ON assistant_actions(project_id);
