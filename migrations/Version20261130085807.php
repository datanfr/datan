<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Jetons d'accès à l'image CSV des tables (`/export/tables`), émis par un
 * administrateur depuis `/admin/jetons-export` : successeurs des `api_keys` du
 * site d'origine. Seule l'empreinte du jeton est gardée (cf. JetonExport).
 *
 * `COLLATE` en toutes lettres : avec le seul `CHARACTER SET`, MariaDB 11.4
 * donne `utf8mb4_general_ci` à la table, et la première comparaison avec une
 * colonne `unicode_ci` lève « Illegal mix of collations » (CLAUDE.md).
 */
final class Version20261130085807 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table jeton_export : jetons d\'accès à l\'export CSV des tables, émis depuis l\'administration.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE jeton_export (id INT AUTO_INCREMENT NOT NULL, libelle VARCHAR(100) NOT NULL, prefixe VARCHAR(8) NOT NULL, empreinte CHAR(64) NOT NULL, cree_le DATETIME NOT NULL, dernier_usage_le DATETIME DEFAULT NULL, revoque_le DATETIME DEFAULT NULL, cree_par_id INT DEFAULT NULL, UNIQUE INDEX uniq_jeton_export_empreinte (empreinte), INDEX IDX_7F98F0BFC29C013 (cree_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->addSql('ALTER TABLE jeton_export ADD CONSTRAINT FK_7F98F0BFC29C013 FOREIGN KEY (cree_par_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE jeton_export DROP FOREIGN KEY FK_7F98F0BFC29C013');
        $this->addSql('DROP TABLE jeton_export');
    }
}
