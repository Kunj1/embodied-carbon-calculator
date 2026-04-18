-- Embodied Carbon Calculator - MySQL schema
-- Hostinger MySQL 5.7+ / 8.0 compatible
-- Charset: utf8mb4 throughout
--
-- Load via Hostinger phpMyAdmin -> SQL tab, paste this file, execute.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------
-- jobs: one row per uploaded model + optimization run
-- ----------------------------------------------------------------------
DROP TABLE IF EXISTS `jobs`;
CREATE TABLE `jobs` (
    `id`                 CHAR(36)      NOT NULL,             -- UUIDv4
    `created_at`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `status`             VARCHAR(32)   NOT NULL DEFAULT 'created',
                            -- created | uploaded | parsed | assigned | baseline_done
                            -- | running | complete | failed
    `current_algo`       VARCHAR(64)   NULL,
    `current_algo_idx`   TINYINT       NOT NULL DEFAULT 0,   -- 0..12
    `total_algos`        TINYINT       NOT NULL DEFAULT 12,
    `percent`            DECIMAL(5,2)  NOT NULL DEFAULT 0,
    `model_filename`     VARCHAR(255)  NULL,
    `model_format`       VARCHAR(16)   NULL,                 -- obj | gltf | ifc
    `model_size_bytes`   INT UNSIGNED  NULL,
    `building_type`      VARCHAR(64)   NULL,
    `location`           VARCHAR(128)  NULL,
    `lifecycle_stages`   VARCHAR(64)   NOT NULL DEFAULT 'A1,A2,A3,A4,A5',
    `seed`               INT UNSIGNED  NULL,
    `error_message`      TEXT          NULL,
    PRIMARY KEY (`id`),
    KEY `idx_jobs_status` (`status`),
    KEY `idx_jobs_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- elements: one row per parsed building element
-- ----------------------------------------------------------------------
DROP TABLE IF EXISTS `elements`;
CREATE TABLE `elements` (
    `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    `job_id`       CHAR(36)       NOT NULL,
    `element_idx`  INT UNSIGNED   NOT NULL,                  -- ordinal in the parsed model
    `type`         VARCHAR(32)    NOT NULL,                  -- wall | slab | column | roof | window | floor | door | other
    `name`         VARCHAR(128)   NULL,
    `volume_m3`    DECIMAL(14,6)  NOT NULL DEFAULT 0,
    `area_m2`      DECIMAL(14,6)  NOT NULL DEFAULT 0,
    `source_ref`   VARCHAR(128)   NULL,                      -- e.g. obj group name, ifc GlobalId
    PRIMARY KEY (`id`),
    KEY `idx_elements_job` (`job_id`),
    CONSTRAINT `fk_elements_job` FOREIGN KEY (`job_id`)
        REFERENCES `jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- materials_assigned: chosen material per element (baseline + post-opt)
-- ----------------------------------------------------------------------
DROP TABLE IF EXISTS `materials_assigned`;
CREATE TABLE `materials_assigned` (
    `id`               INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    `job_id`           CHAR(36)       NOT NULL,
    `element_id`       INT UNSIGNED   NOT NULL,
    `material_key`     VARCHAR(64)    NOT NULL,              -- key into ice_database.json
    `thickness_mm`     DECIMAL(8,2)   NULL,
    `manual_override`  TINYINT(1)     NOT NULL DEFAULT 0,
    `assignment_type`  VARCHAR(16)    NOT NULL DEFAULT 'baseline',  -- baseline | optimized
    `algo_name`        VARCHAR(64)    NULL,                  -- which algo produced this (for optimized)
    PRIMARY KEY (`id`),
    KEY `idx_ma_job_type` (`job_id`, `assignment_type`),
    KEY `idx_ma_element` (`element_id`),
    CONSTRAINT `fk_ma_job` FOREIGN KEY (`job_id`)
        REFERENCES `jobs` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ma_element` FOREIGN KEY (`element_id`)
        REFERENCES `elements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- algo_runs: one row per algorithm execution (12 per job + 1 baseline)
-- ----------------------------------------------------------------------
DROP TABLE IF EXISTS `algo_runs`;
CREATE TABLE `algo_runs` (
    `id`             INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    `job_id`         CHAR(36)       NOT NULL,
    `algo_name`      VARCHAR(64)    NOT NULL,
    `algo_idx`       TINYINT        NOT NULL DEFAULT 0,      -- 0=baseline, 1..12 = algos
    `status`         VARCHAR(16)    NOT NULL DEFAULT 'pending', -- pending | running | done | failed
    `started_at`     DATETIME       NULL,
    `finished_at`    DATETIME       NULL,
    `exec_time_s`    DECIMAL(10,3)  NULL,
    `iterations`     INT UNSIGNED   NULL,
    `population`     INT UNSIGNED   NULL,
    `hypervolume`    DECIMAL(18,6)  NULL,
    `best_carbon`    DECIMAL(18,6)  NULL,                    -- kgCO2e
    `best_cost`      DECIMAL(18,2)  NULL,
    `pareto_count`   INT UNSIGNED   NULL,
    `result_path`    VARCHAR(255)   NULL,                    -- relative path to JSON blob
    `error_message`  TEXT           NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_algorun_job_algo` (`job_id`, `algo_name`),
    KEY `idx_algorun_job` (`job_id`),
    CONSTRAINT `fk_algorun_job` FOREIGN KEY (`job_id`)
        REFERENCES `jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
