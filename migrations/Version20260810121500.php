<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Historisation des contrats : les champs contractuels de `user` deviennent une
 * table `contract` datée, avec date de fin prévue et possibilité d'enchaîner
 * plusieurs contrats (intercontrat inclus).
 */
final class Version20260810121500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Extrait les champs de contrat de la table user vers une table contract historisée';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE contract (
                id INT AUTO_INCREMENT NOT NULL,
                user_id INT NOT NULL,
                type VARCHAR(255) NOT NULL,
                job_title VARCHAR(255) DEFAULT NULL,
                start_date DATE NOT NULL,
                end_date DATE DEFAULT NULL,
                weekly_hours DOUBLE PRECISION DEFAULT NULL,
                working_days_per_week INT DEFAULT 5 NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME DEFAULT NULL,
                INDEX IDX_E98F2859A76ED395 (user_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
            SQL);
        $this->addSql('ALTER TABLE contract ADD CONSTRAINT FK_E98F2859A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');

        // Reprise de l'existant : un contrat ouvert par utilisateur déjà renseigné.
        // Un profil sans date de début ou sans type n'a pas d'ancrage possible —
        // son contrat est à ressaisir depuis le profil.
        $this->addSql(<<<'SQL'
            INSERT INTO contract (user_id, type, job_title, start_date, end_date, weekly_hours, working_days_per_week, created_at, updated_at)
            SELECT id, contract_type, job_title, contract_start_date, NULL, weekly_hours, COALESCE(working_days_per_week, 5), NOW(), NOW()
            FROM user
            WHERE contract_start_date IS NOT NULL AND contract_type IS NOT NULL
            SQL);

        $this->addSql('ALTER TABLE user DROP contract_type, DROP weekly_hours, DROP contract_start_date, DROP job_title, DROP working_days_per_week');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE user
                ADD contract_type VARCHAR(255) DEFAULT NULL,
                ADD weekly_hours DOUBLE PRECISION DEFAULT NULL,
                ADD contract_start_date DATE DEFAULT NULL,
                ADD job_title VARCHAR(255) DEFAULT NULL,
                ADD working_days_per_week INT DEFAULT 5 NOT NULL
            SQL);

        // Repli sur le contrat le plus ancien : le modèle mono-contrat ne peut pas
        // représenter l'historique, les contrats suivants sont perdus.
        $this->addSql(<<<'SQL'
            UPDATE user u
            SET u.contract_type = (SELECT c.type FROM contract c WHERE c.user_id = u.id ORDER BY c.start_date ASC, c.id ASC LIMIT 1),
                u.job_title = (SELECT c.job_title FROM contract c WHERE c.user_id = u.id ORDER BY c.start_date ASC, c.id ASC LIMIT 1),
                u.contract_start_date = (SELECT c.start_date FROM contract c WHERE c.user_id = u.id ORDER BY c.start_date ASC, c.id ASC LIMIT 1),
                u.weekly_hours = (SELECT c.weekly_hours FROM contract c WHERE c.user_id = u.id ORDER BY c.start_date ASC, c.id ASC LIMIT 1),
                u.working_days_per_week = (SELECT c.working_days_per_week FROM contract c WHERE c.user_id = u.id ORDER BY c.start_date ASC, c.id ASC LIMIT 1)
            WHERE EXISTS (SELECT 1 FROM contract c WHERE c.user_id = u.id)
            SQL);

        $this->addSql('ALTER TABLE contract DROP FOREIGN KEY FK_E98F2859A76ED395');
        $this->addSql('DROP TABLE contract');
    }
}
