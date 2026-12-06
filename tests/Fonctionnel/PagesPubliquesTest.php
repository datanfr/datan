<?php

namespace App\Tests\Fonctionnel;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chaque page publique répond 200 sur le jeu de données de test, et porte les
 * en-têtes de cache qui la font vivre du reverse proxy (CLAUDE.md, « Cache
 * HTTP sur toute page publique »).
 *
 * La liste est tenue complète par RoutesCouvertesTest : une route publique
 * ajoutée sans adresse ici le fait échouer.
 */
final class PagesPubliquesTest extends PageTestCase
{
    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        $adresses = [
            '/',
            // Députés
            '/deputes',
            '/deputes/inactifs',
            '/deputes/legislature-16',
            '/index_departements',
            '/deputes/haute-garonne-31',
            '/deputes/haute-garonne-31/depute_hadrien-clouet',
            '/deputes/haute-garonne-31/depute_hadrien-clouet/votes',
            '/deputes/haute-garonne-31/depute_hadrien-clouet/legislature-16',
            // Une ancienne députée : la fiche d'une législature passée passe par l'autre branche de _bio.
            '/deputes/yvelines-78/depute_aurore-berge/legislature-16',
            '/deputes/haute-garonne-31/ville_toulouse',
            '/deputes/corse-du-sud-2a/ville_ajaccio',
            // Groupes
            '/groupes',
            '/groupes/inactifs',
            '/groupes/legislature-16',
            '/groupes/legislature-17/lfi-nfp',
            '/groupes/legislature-17/lfi-nfp/membres',
            '/groupes/legislature-17/lfi-nfp/votes',
            '/groupes/legislature-17/lfi-nfp/votes/all',
            '/groupes/legislature-17/lfi-nfp/statistiques',
            '/partis-politiques',
            '/partis-politiques/ps',
            '/commissions',
            '/commissions/affaires-culturelles-et-education',
            // Votes
            '/votes',
            '/votes/decryptes',
            '/votes/decryptes/societe',
            '/votes/legislature-17',
            '/votes/legislature-17/2026',
            '/votes/legislature-17/2026/11',
            '/votes/legislature-17/vote_8280',
            '/votes/legislature-17/vote_10362',
            '/votes/legislature-17/vote_8280/explication_PA793736',
            // Statistiques et outils
            '/statistiques',
            '/statistiques/aide',
            '/statistiques/deputes-loyaute',
            '/outils/coalition-simulateur',
            '/questionnaire',
            // Élections
            '/elections',
            '/elections/legislatives-2024',
            '/elections/municipales-2026',
            '/elections/europeennes-2024',
            '/elections/resultats/haute-garonne-31',
            '/elections/resultats/haute-garonne-31/ville_toulouse',
            '/parrainages-2022',
            // Éditorial
            '/blog',
            '/blog/categorie/actualite-politique',
            '/blog/actualite-politique/gabarit-darticle',
            '/faq',
            '/a-propos',
            '/mentions-legales',
            '/soutenir',
            // Comptes et formulaires
            '/newsletter',
            '/login',
            '/register',
            '/password',
            '/demande-compte-depute',
            // Intégrations, recherche, fichiers pour les robots
            '/iframe',
            '/iframe/depute/hadrien-clouet',
            '/recherche/toulouse',
            '/search_api?q=clouet',
            '/campaign/current_active_campaigns',
            '/robots.txt',
            '/sitemap.xml',
            '/sitemap-deputes-1.xml',
            '/sitemap-deputes-inactifs-1.xml',
            '/sitemap-groupes-1.xml',
            '/sitemap-groupes-inactifs-1.xml',
            '/sitemap-partis-politiques-1.xml',
            '/sitemap-votes-1.xml',
            '/sitemap-localites-d-1.xml',
            '/sitemap-localites-v-1.xml',
            '/sitemap-elections-1.xml',
            '/sitemap-elections-d-1.xml',
            '/sitemap-elections-v-1.xml',
            '/sitemap-categories-1.xml',
            '/sitemap-posts-1.xml',
            '/sitemap-structure-1.xml',
            // API publique en lecture
            '/api/deputes',
        ];

        foreach ($adresses as $adresse) {
            yield $adresse => [$adresse];
        }
    }

    #[DataProvider('pages')]
    public function testLaPageRepond200(string $adresse): void
    {
        $reponse = self::obtenir($adresse);

        self::assertSame(Response::HTTP_OK, $reponse->getStatusCode(), $adresse);
    }

    /** @return iterable<string, array{string}> */
    public static function pagesEnCache(): iterable
    {
        foreach (self::pages() as $nom => [$adresse]) {
            // Les pages de compte, la recherche et l'API ont leur propre régime.
            if (preg_match('#^/(login|register|password|newsletter|demande-compte-depute|search_api|api/|campaign/)#', $adresse)) {
                continue;
            }
            yield $nom => [$adresse];
        }
    }

    /**
     * `setPublic()` + `setSharedMaxAge()` : sans eux, le reverse proxy ne garde
     * pas la page et chaque visite la recalcule (CLAUDE.md, « Cache HTTP »).
     */
    #[DataProvider('pagesEnCache')]
    public function testLaPageSeMetEnCache(string $adresse): void
    {
        $reponse = self::obtenir($adresse);

        self::assertTrue($reponse->headers->hasCacheControlDirective('public'), $adresse.' : '.$reponse->headers->get('Cache-Control'));
        self::assertGreaterThan(0, (int) $reponse->headers->getCacheControlDirective('s-maxage'), $adresse);
    }

    public function testLExportDesTablesExigeUnJeton(): void
    {
        $client = self::navigateur();
        $client->catchExceptions(true);
        $client->request('GET', '/export/tables');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $client->getResponse()->getStatusCode());
    }

    public function testUneAdresseInconnueRepond404(): void
    {
        $client = self::navigateur();
        $client->catchExceptions(true);
        $client->request('GET', '/deputes/haute-garonne-31/depute_personne-inconnue');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }
}
