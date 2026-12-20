-- ARCHIVE: hand-written schema changes used before Doctrine migrations (December 2026).
-- Everything here is applied in production and covered by migrations/Version20261220064233.php
-- (baseline) and migrations/Version20261220064337.php (catch-up). Do not add to this file.



-- V1 : score_form_per_page (default 20 — stored only when user overrides)
-- V2 candidates : forum_topics_per_page, forum_messages_per_page, leaderboard_limit

-- Feature: 2fa-totp
ALTER TABLE pnu_user
    ADD COLUMN totp_secret VARCHAR(255) DEFAULT NULL,
    ADD COLUMN totp_enabled TINYINT(1) NOT NULL DEFAULT 0;

-- Feature: context-gaming-platform
CREATE TABLE vgr_player_platform_connection (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    player_id   INT NOT NULL,
    platform    VARCHAR(50) NOT NULL,
    external_id VARCHAR(255) NOT NULL,
    username    VARCHAR(255) DEFAULT NULL,
    linked_at   DATETIME NOT NULL,
    token_data  TEXT NULL,
    UNIQUE KEY uq_player_platform (player_id, platform),
    CONSTRAINT fk_platform_connection_player FOREIGN KEY (player_id) REFERENCES vgr_player(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature: map-igdb-game
ALTER TABLE vgr_platform
    ADD COLUMN igdb_platform_id INT NULL,
    ADD CONSTRAINT fk_vgr_platform_igdb FOREIGN KEY (igdb_platform_id) REFERENCES igdb_platform(id) ON DELETE SET NULL;

-- Feature: remove-game-status-created
UPDATE vgr_game SET status = 'ADD_SCORE' WHERE status = 'CREATED';
ALTER TABLE vgr_game ALTER COLUMN status SET DEFAULT 'ADD_SCORE';

-- Feature: serie-nbpost
ALTER TABLE vgr_serie ADD COLUMN nb_post INT NOT NULL DEFAULT 0;

-- Feature: player-donation-maj-badges
ALTER TABLE vgr_player ADD COLUMN donation INT NOT NULL DEFAULT 0;

-- Feature: admin-send-group-messages
-- group_type/group_id generic pair (no FK: polymorphic target, same convention as Player.user_id)
-- so adding a new group type later (e.g. Team) does not require a new table.
CREATE TABLE vgr_group_message_broadcast (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    group_type       VARCHAR(20) NOT NULL,
    group_id         INT NOT NULL,
    sender_user_id   INT NOT NULL,
    subject          VARCHAR(255) NOT NULL,
    message          LONGTEXT NOT NULL,
    recipient_count  INT NOT NULL,
    created_at       DATETIME NOT NULL,
    updated_at       DATETIME NOT NULL,
    INDEX idx_group_message_broadcast_group (group_type, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feature: player-nb-game-completed
-- Counter: number of games where the player posted a score on every non-DLC chart.
-- First step towards a future tiered badge (thresholds not decided yet).
ALTER TABLE vgr_player ADD COLUMN nb_game_completed INT NOT NULL DEFAULT 0;

-- One-off backfill: populate nb_game_completed from existing vgr_player_game data
-- (same logic as PlayerGameRepository::countCompletedGames). Run once after the
-- ALTER TABLE above; the column then keeps itself up to date via UpdatePlayerDataHandler.
UPDATE vgr_player p
LEFT JOIN (
    SELECT pg.player_id, COUNT(*) AS nb
    FROM vgr_player_game pg
    INNER JOIN (
        SELECT game_id, SUM(nb_chart) AS total_nb_chart
        FROM vgr_group
        WHERE is_dlc = 0
        GROUP BY game_id
    ) g ON g.game_id = pg.game_id
    WHERE pg.nb_chart_without_dlc > 0
      AND pg.nb_chart_without_dlc = g.total_nb_chart
    GROUP BY pg.player_id
) completed ON completed.player_id = p.id
SET p.nb_game_completed = COALESCE(completed.nb, 0);

-- 11 tiered badges for the new GameCompleted type (picture left at the Badge
-- entity default; update via BadgeAdmin once artwork exists). Awarded by the
-- existing daily cron vgr:badge:update-simple (idempotent, additive only).
INSERT INTO vgr_badge (dtype, type, picture, value, nb_player) VALUES
    ('Badge', 'GameCompleted', 'default.gif', 1, 0),
    ('Badge', 'GameCompleted', 'default.gif', 5, 0),
    ('Badge', 'GameCompleted', 'default.gif', 10, 0),
    ('Badge', 'GameCompleted', 'default.gif', 25, 0),
    ('Badge', 'GameCompleted', 'default.gif', 50, 0),
    ('Badge', 'GameCompleted', 'default.gif', 75, 0),
    ('Badge', 'GameCompleted', 'default.gif', 100, 0),
    ('Badge', 'GameCompleted', 'default.gif', 125, 0),
    ('Badge', 'GameCompleted', 'default.gif', 150, 0),
    ('Badge', 'GameCompleted', 'default.gif', 175, 0),
    ('Badge', 'GameCompleted', 'default.gif', 200, 0);

-- Feature: analyse-group-player (replace PLAYER / PlayerDisabled* user groups by vgr_player.score_ban)
ALTER TABLE vgr_player
    ADD COLUMN score_ban VARCHAR(10) DEFAULT NULL,
    ADD COLUMN score_banned_at DATETIME DEFAULT NULL;

-- Migrate existing bans (manual wins over auto); ban date unknown for legacy data
UPDATE vgr_player p
    JOIN pnu_user_group ug ON ug.user_id = p.user_id AND ug.group_id = 9
    SET p.score_ban = 'auto';
UPDATE vgr_player p
    JOIN pnu_user_group ug ON ug.user_id = p.user_id AND ug.group_id = 10
    SET p.score_ban = 'manual';

-- Remove the groups 2 (PLAYER), 9 (PlayerDisabledAuto), 10 (PlayerDisabledManual)
DELETE FROM pnu_user_group WHERE group_id IN (2, 9, 10);
DELETE FROM pnu_group WHERE id IN (2, 9, 10);
