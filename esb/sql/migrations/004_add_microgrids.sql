-- =========================================================================
-- Migration: microgrids (portfolio rollups of existing projects)
-- Safe to run against an existing database - only adds two new tables,
-- doesn't touch `projects` or anything else.
-- =========================================================================

CREATE TABLE IF NOT EXISTS microgrids (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    name            VARCHAR(150) NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS microgrid_projects (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    microgrid_id    INT UNSIGNED NOT NULL,
    project_id      INT UNSIGNED NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_microgrid_project (microgrid_id, project_id),
    FOREIGN KEY (microgrid_id) REFERENCES microgrids(id) ON DELETE CASCADE,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
