<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261222080918 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link a Twitch channel to a player and add its active flag';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE pnt_channel ADD is_active TINYINT DEFAULT 1 NOT NULL, ADD player_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE pnt_channel ADD CONSTRAINT FK_4457F55699E6F5DF FOREIGN KEY (player_id) REFERENCES vgr_player (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_4457F55699E6F5DF ON pnt_channel (player_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE pnt_channel DROP FOREIGN KEY FK_4457F55699E6F5DF');
        $this->addSql('DROP INDEX UNIQ_4457F55699E6F5DF ON pnt_channel');
        $this->addSql('ALTER TABLE pnt_channel DROP is_active, DROP player_id');
    }
}
