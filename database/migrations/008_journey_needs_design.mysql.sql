-- BUNYAN journey expansion: project needs, journey progress, design customization, assistant actions (additive only)
CREATE TABLE IF NOT EXISTS project_needs (
    project_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    bedrooms INT NOT NULL DEFAULT 3,
    majlis INT NOT NULL DEFAULT 1,
    living_rooms INT NOT NULL DEFAULT 1,
    kitchens INT NOT NULL DEFAULT 1,
    bathrooms INT NOT NULL DEFAULT 2,
    parking TINYINT(1) NOT NULL DEFAULT 0,
    preferences TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_project_needs_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journey_progress (
    project_id BIGINT UNSIGNED NOT NULL,
    stage_key VARCHAR(40) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    completed_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (project_id, stage_key),
    CONSTRAINT fk_journey_progress_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS design_customizations (
    project_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    palette_key VARCHAR(40) NOT NULL DEFAULT 'bunyan',
    interior_wall_color VARCHAR(7) NOT NULL DEFAULT '#F3EFE6',
    exterior_wall_color VARCHAR(7) NOT NULL DEFAULT '#E8DFCE',
    floor_material VARCHAR(40) NOT NULL DEFAULT 'wood_light',
    finish_style VARCHAR(40) NOT NULL DEFAULT 'modern',
    furniture_style VARCHAR(40) NOT NULL DEFAULT 'modern',
    door_style VARCHAR(40) NOT NULL DEFAULT 'wood',
    window_style VARCHAR(40) NOT NULL DEFAULT 'dark_frame',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_design_customizations_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistant_actions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    suggestion_key VARCHAR(80) NOT NULL,
    action VARCHAR(20) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assistant_actions_project_key_action (project_id, suggestion_key, action),
    KEY idx_assistant_actions_project (project_id),
    CONSTRAINT fk_assistant_actions_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_assistant_actions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
