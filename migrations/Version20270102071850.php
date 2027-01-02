<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20270102071850 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the player console collection';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE vgr_player_console (id INT AUTO_INCREMENT NOT NULL, position INT NOT NULL, comment VARCHAR(255) DEFAULT NULL, picture VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, player_id INT NOT NULL, platform_id INT NOT NULL, UNIQUE INDEX uniq_player_console (player_id, platform_id), INDEX IDX_F7E3342499E6F5DF (player_id), INDEX IDX_F7E33424FFE6496F (platform_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE vgr_player_console ADD CONSTRAINT FK_F7E3342499E6F5DF FOREIGN KEY (player_id) REFERENCES vgr_player (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE vgr_player_console ADD CONSTRAINT FK_F7E33424FFE6496F FOREIGN KEY (platform_id) REFERENCES vgr_platform (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vgr_player_console DROP FOREIGN KEY FK_F7E3342499E6F5DF');
        $this->addSql('ALTER TABLE vgr_player_console DROP FOREIGN KEY FK_F7E33424FFE6496F');
        $this->addSql('DROP TABLE vgr_player_console');
    }
}
