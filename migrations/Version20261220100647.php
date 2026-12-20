<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\IrreversibleMigration;

/**
 * Moves every table of the main database to utf8mb4_unicode_ci, the database default and the
 * collation Doctrine uses for new tables: the utf8mb3 tables (no emoji or other 4-byte characters)
 * and the utf8mb4_general_ci ones (mixing collations fails on joins). doctrine_migration_versions,
 * owned by the migrations bundle, is left as is.
 *
 * Checked on a production copy before writing it: no unique index gets duplicates under the new
 * collation, no index goes over 3072 bytes, no TEXT column would be widened to MEDIUMTEXT.
 *
 * The CONVERT statements rebuild the tables (copy algorithm, writes blocked meanwhile): run it with
 * maintenance mode on, which the deploy does.
 */
final class Version20261220100647 extends AbstractMigration
{
    private const string TARGET = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

    /** Tables with string columns: converted, which rebuilds them. */
    private const array TABLES_WITH_STRINGS = [
        'pna_article', 'pna_comment', 'pnf_category', 'pnf_forum', 'pnf_message', 'pnf_topic',
        'pnf_topic_type', 'pnm_message', 'pnp_partner', 'pnu_group', 'pnu_user', 'vgr_badge',
        'vgr_chart', 'vgr_chartlib', 'vgr_charttype', 'vgr_country', 'vgr_country_translation',
        'vgr_game', 'vgr_group', 'vgr_picture', 'vgr_platform', 'vgr_player', 'vgr_player_chart',
        'vgr_proof', 'vgr_proof_request', 'vgr_rule', 'vgr_rule_translation', 'vgr_serie',
        'vgr_team_request', 'vgr_video_comment',
    ];

    /** Tables without string columns: only their default changes, without a rebuild. */
    private const array TABLES_WITHOUT_STRINGS = [
        'pnu_user_group', 'vgr_friend', 'vgr_game_platform', 'vgr_lostposition', 'vgr_player_badge',
        'vgr_player_chartlib', 'vgr_player_game', 'vgr_player_group', 'vgr_player_platform',
        'vgr_player_serie', 'vgr_rule_game', 'vgr_team_badge', 'vgr_team_chart', 'vgr_team_game',
        'vgr_team_group',
    ];

    public function getDescription(): string
    {
        return 'Move every table to utf8mb4_unicode_ci';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MySQL80Platform,
            'Migration can only be executed safely on MySQL 8.'
        );

        foreach (self::TABLES_WITHOUT_STRINGS as $table) {
            $this->addSql(sprintf('ALTER TABLE %s DEFAULT %s', $table, self::TARGET));
        }
        foreach (self::TABLES_WITH_STRINGS as $table) {
            $this->addSql(sprintf('ALTER TABLE %s CONVERT TO %s', $table, self::TARGET));
        }
    }

    public function down(Schema $schema): void
    {
        throw new IrreversibleMigration('Converting back to utf8mb3 would lose the 4-byte characters stored since.');
    }
}
