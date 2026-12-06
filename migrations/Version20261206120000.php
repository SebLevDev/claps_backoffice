<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Event: lien optionnel vers la page de l\'événement (affiché dans l\'agenda)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD link VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP link');
    }
}
