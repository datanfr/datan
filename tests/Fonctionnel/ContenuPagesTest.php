<?php

namespace App\Tests\Fonctionnel;

use Doctrine\DBAL\Connection;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Ce que les pages clés affichent, pas seulement qu'elles répondent : les
 * données du jeu de test doivent arriver jusqu'au HTML servi, car c'est ce
 * HTML que lisent les moteurs de recherche et que garde le cache.
 *
 * Les valeurs attendues viennent de tests/donnees/ : scrutin 8280 de la 17e
 * (291 pour, 241 contre, 29 abstentions), groupe LFI-NFP, Toulouse découpée en
 * cinq circonscriptions (complements.sql).
 */
final class ContenuPagesTest extends PageTestCase
{
    private static function page(string $adresse): Crawler
    {
        $client = self::navigateur();
        $crawler = $client->request('GET', $adresse);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /** Texte visible, espaces réduits : la mise en forme ne compte pas. */
    private static function texte(Crawler $crawler): string
    {
        return (string) preg_replace('/\s+/u', ' ', $crawler->filter('body')->text());
    }

    public function testFicheDepute(): void
    {
        $crawler = self::page('/deputes/haute-garonne-31/depute_hadrien-clouet');

        self::assertSame('Hadrien Clouet - Activité Parlementaire | Datan', $crawler->filter('title')->text());
        self::assertSame('Hadrien Clouet', trim($crawler->filter('h1')->text()));
        self::assertStringEndsWith('/deputes/haute-garonne-31/depute_hadrien-clouet', (string) $crawler->filter('link[rel="canonical"]')->attr('href'));
        $texte = self::texte($crawler);
        self::assertStringContainsString('La France insoumise', $texte);
        foreach (['Qui est-il ?', 'Son élection', 'Son comportement politique'] as $bloc) {
            self::assertStringContainsString($bloc, $texte);
        }
        // Les autres députés du département, en pied de fiche.
        self::assertGreaterThan(0, $crawler->filter('a[href*="/deputes/haute-garonne-31/depute_"]')->count());
    }

    public function testPageGroupe(): void
    {
        $crawler = self::page('/groupes/legislature-17/lfi-nfp');

        self::assertSame('La France insoumise - NFP', trim($crawler->filter('h1')->text()));
        self::assertStringContainsString('Comportement politique', self::texte($crawler));

        $membres = self::page('/groupes/legislature-17/lfi-nfp/membres');
        self::assertStringContainsString('Hadrien Clouet', self::texte($membres));
    }

    public function testRoleEnCommission(): void
    {
        // Deux fonctions ouvertes aux affaires sociales, « Membre » et
        // « Vice-Président » : la plus élevée l'emporte, dans un ordre des
        // lignes comme dans l'autre. Sans critère, chaque moteur prenait la sienne.
        $fiche = '/deputes/haute-garonne-31/depute_hadrien-clouet';
        $phrase = 'Hadrien Clouet est vice-président de la Commission des affaires sociales.';
        self::assertStringContainsString($phrase, self::texte(self::page($fiche)));

        // Les deux qualités échangent leur ligne, dans la transaction que DAMA annule.
        self::getContainer()->get(Connection::class)->executeStatement(
            "UPDATE fonction_commission fc JOIN depute d ON d.id = fc.depute_id
             SET fc.code_qualite = IF(fc.code_qualite = 'Membre', 'Vice-Président', 'Membre')
             WHERE d.slug = 'hadrien-clouet' AND fc.date_fin IS NULL
               AND fc.code_qualite IN ('Membre', 'Vice-Président')",
        );
        self::assertStringContainsString($phrase, self::texte(self::page($fiche)));
    }

    public function testAutresDeputesHomonymes(): void
    {
        // Tous les autres membres du groupe portent le même nom, dans la
        // transaction que DAMA annule : le prénom doit choisir les quinze affichés.
        $connexion = self::getContainer()->get(Connection::class);
        $connexion->executeStatement("UPDATE depute SET lastname = 'Martin' WHERE slug <> 'hadrien-clouet'");

        $liens = self::page('/deputes/haute-garonne-31/depute_hadrien-clouet')
            ->filter('.bloc-others .row.mb-5 a.membre')
            ->each(static fn (Crawler $lien) => trim($lien->text()));
        $prenoms = $connexion->fetchFirstColumn(
            "SELECT CONCAT(d.firstname, ' Martin') FROM depute d
             JOIN depute clouet ON clouet.groupe_id = d.groupe_id AND clouet.slug = 'hadrien-clouet'
             WHERE d.id <> clouet.id AND d.dpt_slug IS NOT NULL
             ORDER BY d.firstname LIMIT 15",
        );

        self::assertCount(15, $liens);
        self::assertSame($prenoms, $liens);
    }

    public function testGroupesDeMemeEffectif(): void
    {
        // GDR et UDR comptent dix-sept membres chacun au scrutin 8280 ; ici tous
        // les groupes sont à égalité, et le nom doit donner l'ordre.
        $connexion = self::getContainer()->get(Connection::class);
        $connexion->executeStatement(
            'UPDATE vote_groupe vg JOIN scrutin s ON s.id = vg.scrutin_id
             SET vg.nombre_membres_groupe = 50 WHERE s.numero = 8280 AND s.legislature = 17',
        );

        $adresses = self::page('/votes/legislature-17/vote_8280')
            ->filter('td a[href*="/groupes/legislature-17/"]')
            ->each(static fn (Crawler $lien) => basename((string) $lien->attr('href')));
        $attendu = $connexion->fetchFirstColumn(
            'SELECT LOWER(g.libelle_abrev) FROM vote_groupe vg
             JOIN groupe g ON g.id = vg.groupe_id JOIN scrutin s ON s.id = vg.scrutin_id
             WHERE s.numero = 8280 AND s.legislature = 17 ORDER BY g.libelle',
        );

        self::assertNotEmpty($adresses);
        self::assertSame(array_values(array_intersect($attendu, $adresses)), array_values(array_unique($adresses)));
    }

    public function testPagePartis(): void
    {
        // 129 députés portent le rattachement au RN, dont 119 en exercice : seuls
        // ceux-ci comptent. MySQL 8.4 comptait les 129 sous l'ancienne requête,
        // que MariaDB comptait juste : ce test ne protège que sur MySQL.
        self::assertStringContainsString('Actuellement, 119 députés sont rattachés financièrement', self::texte(self::page('/partis-politiques/rn')));
    }

    public function testPageVote(): void
    {
        $crawler = self::page('/votes/legislature-17/vote_8280');

        // Le titre du décryptage l'emporte sur l'intitulé officiel du scrutin.
        self::assertSame('Aide à mourir', trim($crawler->filter('h1')->text()));
        $texte = self::texte($crawler);
        self::assertStringContainsString('Au total, 561 députés ont pris part au vote : 52 % ont voté en faveur, 43 % ont voté contre, et 5 % se sont abstenus.', $texte);
        self::assertStringContainsString('La position des groupes', $texte);
    }

    public function testPageVille(): void
    {
        $crawler = self::page('/deputes/haute-garonne-31/ville_toulouse');

        self::assertSame('Députés élus dans la ville de Toulouse', trim($crawler->filter('h1')->text()));
        $texte = self::texte($crawler);
        foreach (['Hadrien Clouet', 'Anne Stambach-Terrenoir', 'Corinne Vignon', 'François Piquemal', 'Christine Arrighi'] as $depute) {
            self::assertStringContainsString($depute, $texte);
        }
    }

    public function testPageElection(): void
    {
        $crawler = self::page('/elections/legislatives-2024');

        $texte = self::texte($crawler);
        self::assertStringContainsString('Hadrien Clouet Candidat à Haute-Garonne (31) Élu', $texte);

        $resultats = self::texte(self::page('/elections/resultats/haute-garonne-31/ville_toulouse'));
        self::assertStringContainsString('Moudenc', $resultats);
    }

    public function testPagesStatistiques(): void
    {
        $crawler = self::page('/statistiques');
        self::assertSame('L\'Assemblée nationale en chiffres', trim($crawler->filter('h1')->text()));

        $classement = self::page('/statistiques/deputes-loyaute');
        self::assertSame('La proximité des députés à leur groupe', trim($classement->filter('h1')->text()));
        // Un député en exercice par ligne, à quelques sièges vacants près.
        self::assertGreaterThan(550, $classement->filter('tbody tr')->count());
    }
}
