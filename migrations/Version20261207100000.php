<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'MemberShip: date d\'envoi par email de l\'attestation de mutuelle';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member_ship ADD insurance_sent_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member_ship DROP insurance_sent_at');
    }
}
