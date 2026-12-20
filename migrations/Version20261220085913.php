<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220085913 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Twitch: every stream has a game, deleting a game or a channel deletes its streams;'
            . ' remove the Twitch games without a name or Twitch ID, with their streams';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pnt_stream DROP FOREIGN KEY `FK_3DCEAE5372F5A1AA`');
        $this->addSql('ALTER TABLE pnt_stream DROP FOREIGN KEY `FK_3DCEAE53E48FD905`');

        // Games created from streams without a category (the Twitch API returns empty values):
        // they are removed with their streams, and so are the streams without a game.
        $emptyGame = "TRIM(external_id) = '' OR TRIM(name) = ''";
        $this->addSql("DELETE FROM pnt_stream WHERE game_id IS NULL OR game_id IN (SELECT id FROM pnt_game WHERE $emptyGame)");
        $this->addSql("DELETE FROM pnt_game WHERE $emptyGame");

        $this->addSql('ALTER TABLE pnt_stream CHANGE game_id game_id INT NOT NULL');
        $this->addSql('ALTER TABLE pnt_stream ADD CONSTRAINT FK_3DCEAE5372F5A1AA FOREIGN KEY (channel_id) REFERENCES pnt_channel (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pnt_stream ADD CONSTRAINT FK_3DCEAE53E48FD905 FOREIGN KEY (game_id) REFERENCES pnt_game (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // Restores the schema only: the removed games and streams are not restored.
        $this->addSql('ALTER TABLE pnt_stream DROP FOREIGN KEY FK_3DCEAE53E48FD905');
        $this->addSql('ALTER TABLE pnt_stream DROP FOREIGN KEY FK_3DCEAE5372F5A1AA');
        $this->addSql('ALTER TABLE pnt_stream CHANGE game_id game_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE pnt_stream ADD CONSTRAINT `FK_3DCEAE53E48FD905` FOREIGN KEY (game_id) REFERENCES pnt_game (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
        $this->addSql('ALTER TABLE pnt_stream ADD CONSTRAINT `FK_3DCEAE5372F5A1AA` FOREIGN KEY (channel_id) REFERENCES pnt_channel (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
    }
}
