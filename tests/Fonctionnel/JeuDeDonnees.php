<?php

namespace App\Tests\Fonctionnel;

/**
 * Charge le jeu de données des tests fonctionnels dans la base de test.
 *
 * La base est reconstruite par les migrations, puis remplie depuis
 * tests/donnees/jeu-de-test.sql.gz (données seules, cf. tests/donnees/README.md).
 * Reconstruire coûte une vingtaine de secondes : une empreinte du jeu et des
 * migrations, rangée dans la base elle-même, évite de le refaire tant que ni
 * l'un ni les autres n'ont changé.
 *
 * Les tests lisent, sauf ContenuPagesTest::testRoleEnCommission qui échange
 * deux lignes : DAMA enveloppe chacun dans une transaction annulée, pour qu'un
 * test qui écrit ne salisse pas les suivants.
 */
final class JeuDeDonnees
{
    public const FICHIER = __DIR__.'/../donnees/jeu-de-test.sql.gz';
    private const TABLE_EMPREINTE = 'jeu_de_test_empreinte';

    public static function charger(): void
    {
        $racine = dirname(__DIR__, 2);
        $connexion = self::connexion();
        $empreinte = self::empreinte($racine);

        if (self::empreinteEnBase($connexion) === $empreinte) {
            return;
        }

        fwrite(\STDERR, "Jeu de données de test : reconstruction de la base…\n");
        $debut = microtime(true);

        self::viderLaBase($connexion);

        $sortie = [];
        exec(sprintf(
            '%s %s doctrine:migrations:migrate --no-interaction --env=test --no-ansi 2>&1',
            escapeshellarg(\PHP_BINARY),
            escapeshellarg($racine.'/bin/console'),
        ), $sortie, $code);
        if (0 !== $code) {
            fwrite(\STDERR, implode("\n", $sortie)."\n");
            throw new \RuntimeException('Les migrations ont échoué sur la base de test.');
        }

        $sql = gzdecode((string) file_get_contents(self::FICHIER));
        if (false === $sql) {
            throw new \RuntimeException('Jeu de données illisible : '.self::FICHIER);
        }
        $connexion->query('SET FOREIGN_KEY_CHECKS = 0');
        // La table des versions est remplie par les migrations elles-mêmes.
        $connexion->multi_query($sql);
        do {
            if ($resultat = $connexion->store_result()) {
                $resultat->free();
            }
        } while ($connexion->more_results() && $connexion->next_result());
        if ('' !== $connexion->error) {
            throw new \RuntimeException('Chargement du jeu de données : '.$connexion->error);
        }
        $connexion->query('SET FOREIGN_KEY_CHECKS = 1');

        $connexion->query('CREATE TABLE '.self::TABLE_EMPREINTE.' (empreinte CHAR(40) NOT NULL) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $requete = $connexion->prepare('INSERT INTO '.self::TABLE_EMPREINTE.' VALUES (?)');
        $requete->bind_param('s', $empreinte);
        $requete->execute();

        fwrite(\STDERR, sprintf("Jeu de données de test chargé en %.1f s.\n", microtime(true) - $debut));
    }

    private static function connexion(): \mysqli
    {
        $url = parse_url((string) ($_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? ''));
        if (!is_array($url)) {
            throw new \RuntimeException('DATABASE_URL illisible.');
        }
        // Le même suffixe que config/packages/doctrine.yaml (dbname_suffix).
        $base = trim($url['path'] ?? '', '/').'_test'.($_SERVER['TEST_TOKEN'] ?? '');
        mysqli_report(\MYSQLI_REPORT_ERROR | \MYSQLI_REPORT_STRICT);
        $connexion = new \mysqli(
            $url['host'] ?? '127.0.0.1',
            urldecode($url['user'] ?? ''),
            urldecode($url['pass'] ?? ''),
            $base,
            $url['port'] ?? 3306,
        );
        $connexion->set_charset('utf8mb4');

        return $connexion;
    }

    private static function empreinte(string $racine): string
    {
        $migrations = glob($racine.'/migrations/*.php') ?: [];
        sort($migrations);

        return sha1((string) sha1_file(self::FICHIER).'|'.implode('|', array_map('basename', $migrations)));
    }

    private static function empreinteEnBase(\mysqli $connexion): ?string
    {
        try {
            $ligne = $connexion->query('SELECT empreinte FROM '.self::TABLE_EMPREINTE)->fetch_row();
        } catch (\mysqli_sql_exception) {
            return null;
        }

        return is_array($ligne) ? (string) $ligne[0] : null;
    }

    /** Tables et vues une à une : le compte de la CI n'a pas le droit de recréer la base. */
    private static function viderLaBase(\mysqli $connexion): void
    {
        $connexion->query('SET FOREIGN_KEY_CHECKS = 0');
        $objets = $connexion->query('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetch_all();
        foreach ($objets as [$nom, $type]) {
            $connexion->query(('VIEW' === $type ? 'DROP VIEW ' : 'DROP TABLE ').'`'.$nom.'`');
        }
        $connexion->query('SET FOREIGN_KEY_CHECKS = 1');
    }
}
