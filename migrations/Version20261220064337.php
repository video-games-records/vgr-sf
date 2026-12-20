<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\IrreversibleMigration;

/**
 * Catch-up: aligns the production schema (baseline Version20261220064233) with the Doctrine mapping.
 */
final class Version20261220064337 extends AbstractMigration
{
    /** Videos without external_id (2021 "Unknown" links to mails/drives/images), blocking external_id NOT NULL. */
    private const array INVALID_VIDEO_IDS = [5918, 6010, 6147, 6189];

    public function getDescription(): string
    {
        return 'Catch-up: align the production schema with the Doctrine mapping';
    }

    public function isTransactional(): bool
    {
        // MySQL commits implicitly on every DDL statement.
        return false;
    }

    public function up(Schema $schema): void
    {
        // Data fixes, executed right away: they must run before the queued DDL below.
        // Cascades to their 2 CLOSED proofs (670387, 670994), which have no score attached.
        $this->connection->executeStatement(
            'DELETE FROM vgr_video WHERE id IN (' . implode(',', self::INVALID_VIDEO_IDS) . ') AND external_id IS NULL'
        );
        $this->convertTwitchStreamTagsToJson();

        // MySQL refuses to alter a column used by a foreign key (e.g. NULL -> NOT NULL on translatable_id)
        // while the checks are on. NULLs and orphans were checked beforehand: none.
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');

        // These utf8mb3 tables already hold utf8mb4 columns (emojis in articles, videos, team presentations).
        // Without this, the CHANGE statements below would fall back to the table default charset (utf8mb3).
        foreach (['pna_article_translation', 'vgr_team', 'vgr_video'] as $table) {
            $this->addSql(sprintf('ALTER TABLE %s CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $table));
        }

        $this->addSql('ALTER TABLE igdb_game CHANGE created_at created_at DATETIME NOT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE igdb_genre CHANGE created_at created_at DATETIME NOT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE igdb_platform CHANGE created_at created_at DATETIME NOT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE igdb_platform_logo CHANGE created_at created_at DATETIME NOT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE igdb_platform_type CHANGE created_at created_at DATETIME NOT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE messenger_processed_messages CHANGE description description VARCHAR(255) DEFAULT NULL, CHANGE dispatched_at dispatched_at DATETIME NOT NULL, CHANGE received_at received_at DATETIME NOT NULL, CHANGE finished_at finished_at DATETIME NOT NULL, CHANGE memory_usage memory_usage BIGINT NOT NULL');
        $this->addSql('ALTER TABLE pna_article_translation CHANGE translatable_id translatable_id INT NOT NULL, CHANGE title title VARCHAR(255) NOT NULL, CHANGE content content LONGTEXT NOT NULL, CHANGE locale locale VARCHAR(5) NOT NULL');
        $this->addSql('ALTER TABLE pna_article_translation RENAME INDEX pna_article_translation_unique_translation TO article_translation_unique');
        $this->addSql('ALTER TABLE pnf_category CHANGE position position INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE pnf_forum CHANGE position position INT DEFAULT 0 NOT NULL, CHANGE status status VARCHAR(20) DEFAULT \'public\' NOT NULL, CHANGE nb_topic nb_topic INT DEFAULT 0 NOT NULL, CHANGE nb_message nb_message INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE pnf_forum_user_last_visit RENAME INDEX idx_user_last_visited TO idx_forum_user_last_visit_user_date');
        $this->addSql('ALTER TABLE pnf_forum_user_last_visit RENAME INDEX idx_forum_last_visited TO idx_forum_user_last_visit_forum_date');
        $this->addSql('ALTER TABLE pnf_topic CHANGE type_id type_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE pnf_topic_user_last_visit RENAME INDEX idx_user_last_visited TO idx_topic_user_last_visit_user_date');
        $this->addSql('ALTER TABLE pnf_topic_user_last_visit RENAME INDEX idx_topic_last_visited TO idx_topic_user_last_visit_topic_date');
        $this->addSql('DROP INDEX idx_object ON pnm_message');
        $this->addSql('DROP INDEX idx_type ON pnm_message');
        $this->addSql('ALTER TABLE pnp_partner CHANGE created_at created_at DATETIME NOT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE pnt_stream CHANGE tags tags JSON NOT NULL');
        $this->addSql('ALTER TABLE pnu_group CHANGE roles roles JSON NOT NULL');
        $this->addSql('ALTER TABLE pnu_security_event CHANGE user_id user_id INT NOT NULL');
        $this->addSql('ALTER TABLE pnu_user CHANGE roles roles JSON NOT NULL');
        $this->addSql('ALTER TABLE pnu_user_parameter RENAME INDEX idx_user_parameter_user_id TO IDX_1850D80EA76ED395');
        $this->addSql('ALTER TABLE vgr_badge CHANGE type type VARCHAR(255) NOT NULL, CHANGE dtype dtype VARCHAR(255) NOT NULL');
        $this->addSql('ALTER TABLE vgr_country DROP bool_maj, CHANGE slug slug VARCHAR(255) NOT NULL');
        $this->addSql('ALTER TABLE vgr_country_translation CHANGE translatable_id translatable_id INT NOT NULL');
        $this->addSql('ALTER TABLE vgr_country_translation RENAME INDEX vgr_country_translation_unique_translation TO country_translation_unique');
        $this->addSql('ALTER TABLE vgr_game_discord DROP PRIMARY KEY, ADD PRIMARY KEY (discord_id, game_id)');
        $this->addSql('ALTER TABLE vgr_game CHANGE status status VARCHAR(30) DEFAULT \'ADD_SCORE\' NOT NULL, CHANGE forum_id forum_id INT NOT NULL, CHANGE badge_id badge_id INT NOT NULL');
        $this->addSql('ALTER TABLE vgr_game RENAME INDEX fk_bfca2f55e8bdf974 TO IDX_BFCA2F55E8BDF974');
        $this->addSql('DROP INDEX idx_game_platform ON vgr_game_download_url');
        $this->addSql('ALTER TABLE vgr_game_download_url RENAME INDEX platform_id TO IDX_C6C036F1FFE6496F');
        $this->addSql('ALTER TABLE vgr_game_top_ranking RENAME INDEX idx_period_rank TO idx_game_top_ranking_period_rank');
        $this->addSql('ALTER TABLE vgr_group CHANGE slug slug VARCHAR(128) NOT NULL');
        $this->addSql('ALTER TABLE vgr_platform CHANGE picture picture VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE vgr_platform RENAME INDEX fk_vgr_platform_igdb TO IDX_CA6AB560F0EED02C');
        $this->addSql('ALTER TABLE vgr_player CHANGE slug slug VARCHAR(128) NOT NULL');
        $this->addSql('ALTER TABLE vgr_player_chart RENAME INDEX idx_player_chart_last_update_ TO idx_player_chart_last_update');
        $this->addSql('CREATE INDEX idx_last_update ON vgr_player_game (player_id, last_update)');
        $this->addSql('ALTER TABLE vgr_player_platform_connection CHANGE token_data token_data LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE vgr_player_top_ranking RENAME INDEX idx_period_rank TO idx_player_top_ranking_period_rank');
        $this->addSql('ALTER TABLE vgr_proof_request CHANGE player_chart_id player_chart_id INT NOT NULL');
        $this->addSql('ALTER TABLE vgr_rule_translation CHANGE translatable_id translatable_id INT NOT NULL');
        $this->addSql('ALTER TABLE vgr_rule_translation RENAME INDEX vgr_rule_translation_unique_translation TO rule_translation_unique');
        $this->addSql('ALTER TABLE vgr_tag CHANGE is_official is_official TINYINT DEFAULT 0 NOT NULL, CHANGE created_at created_at DATETIME NOT NULL');
        $this->addSql('ALTER TABLE vgr_tag RENAME INDEX name TO UNIQ_EB91C7475E237E06');
        $this->addSql('ALTER TABLE vgr_tag RENAME INDEX idx_official TO idx_is_official');
        $this->addSql('ALTER TABLE vgr_team CHANGE presentation presentation LONGTEXT DEFAULT NULL, CHANGE slug slug VARCHAR(128) NOT NULL');
        $this->addSql('ALTER TABLE vgr_video CHANGE external_id external_id VARCHAR(50) NOT NULL, CHANGE url url VARCHAR(255) NOT NULL, CHANGE slug slug VARCHAR(255) NOT NULL, CHANGE title title VARCHAR(255) DEFAULT NULL, CHANGE description description LONGTEXT DEFAULT NULL, CHANGE thumbnail thumbnail VARCHAR(255) DEFAULT NULL');
        $this->addSql('DROP INDEX IDX_75EA56E016BA31DB ON messenger_messages');
        $this->addSql('DROP INDEX IDX_75EA56E0E3BD61CE ON messenger_messages');
        $this->addSql('DROP INDEX IDX_75EA56E0FB7336F0 ON messenger_messages');
        $this->addSql('ALTER TABLE messenger_messages CHANGE created_at created_at DATETIME NOT NULL, CHANGE available_at available_at DATETIME NOT NULL, CHANGE delivered_at delivered_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages (queue_name, available_at, delivered_at, id)');
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function down(Schema $schema): void
    {
        throw new IrreversibleMigration('Deleted videos and converted Twitch tags cannot be restored.');
    }

    /**
     * pnt_stream.tags was stored with the removed DBAL "array" type (PHP serialize()); the mapping now uses "json".
     */
    private function convertTwitchStreamTagsToJson(): void
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, tags FROM pnt_stream');
        foreach ($rows as $row) {
            if (json_validate((string) $row['tags'])) {
                continue;
            }
            $tags = unserialize((string) $row['tags'], ['allowed_classes' => false]);
            $this->abortIf(!is_array($tags), sprintf('pnt_stream #%s: tags are neither JSON nor a serialized array.', $row['id']));
            $this->connection->executeStatement(
                'UPDATE pnt_stream SET tags = ? WHERE id = ?',
                [json_encode(array_values($tags), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $row['id']]
            );
        }
    }
}
