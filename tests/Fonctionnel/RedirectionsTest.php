<?php

namespace App\Tests\Fonctionnel;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les adresses du site d'origine sont un contrat (CLAUDE.md, « Routage et
 * adresses ») : chacune répond 301 vers la page qui l'a remplacée.
 *
 * Seule l'adresse de destination est vérifiée ici ; que la destination réponde
 * 200 relève de PagesPubliquesTest.
 */
final class RedirectionsTest extends PageTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function redirections(): iterable
    {
        // RedirectionLegacyController : les règles du .htaccess d'origine.
        yield 'vote de la 15e sans législature' => ['/votes/vote_1234', '/votes/legislature-15/vote_1234'];
        yield 'tous les votes de la 15e' => ['/votes/all', '/votes/legislature-15'];
        yield 'votes de la 15e par année' => ['/votes/all/2019', '/votes/legislature-15/2019'];
        yield 'votes de la 15e par mois' => ['/votes/all/2019/03', '/votes/legislature-15/2019/03'];
        yield 'groupe de la 15e sans législature' => ['/groupes/larem', '/groupes/legislature-15/larem'];
        yield 'sous-page d\'un groupe de la 15e' => ['/groupes/lr/membres', '/groupes/legislature-15/lr/membres'];
        yield 'Eva Sas, changée de département' => ['/deputes/essonne-91/depute_eva-sas', '/deputes/paris-75/depute_eva-sas'];
        yield 'Benjamin Lucas, nom d\'usage' => ['/deputes/yvelines-78/depute_benjamin-lucas', '/deputes/yvelines-78/depute_benjamin-lucaslundy'];
        yield 'Caroline Yadan, élue à l\'étranger' => ['/deputes/paris-75/depute_caroline-yadan', '/deputes/francais-de-letranger/depute_caroline-yadan'];
        yield 'filtre des votes d\'un député' => ['/deputes/paris-75/depute_eva-sas/votes/pour', '/deputes/paris-75/depute_eva-sas/votes'];
        yield 'votes d\'un député, « all »' => ['/deputes/paris-75/depute_eva-sas/votes/all', '/deputes/paris-75/depute_eva-sas/votes'];
        yield 'filtre des votes d\'un groupe' => ['/groupes/legislature-17/rn/votes/pour', '/groupes/legislature-17/rn/votes'];
        yield 'ancien tableau de bord' => ['/dashboard-mp', '/dashboard'];
        yield 'sous-page de l\'ancien tableau de bord' => ['/dashboard-mp/explications', '/dashboard/explications'];

        // Adresses déplacées par les contrôleurs eux-mêmes.
        yield 'ancienne rubrique des classements' => ['/classements', '/statistiques'];
        yield 'ancienne page de connexion' => ['/connexion', '/login'];
        yield 'liste des députés de la législature en cours' => ['/deputes/legislature-17', '/deputes'];
        yield 'groupe au sigle abandonné' => ['/groupes/legislature-17/uddplr', '/groupes/legislature-17/udr'];
        yield 'adresse suffixée du groupe qui détient le sigle' => ['/groupes/legislature-17/udr-po872880', '/groupes/legislature-17/udr'];
        yield 'groupes de la législature en cours' => ['/groupes/legislature-17', '/groupes'];

        // Formes non canoniques d'une adresse : une seule URL par page.
        yield 'député sous un autre département' => ['/deputes/paris-75/depute_hadrien-clouet', '/deputes/haute-garonne-31/depute_hadrien-clouet'];
        yield 'député, législature en cours' => ['/deputes/haute-garonne-31/depute_hadrien-clouet/legislature-17', '/deputes/haute-garonne-31/depute_hadrien-clouet'];
        yield 'département en capitales' => ['/deputes/Haute-Garonne-31', '/deputes/haute-garonne-31'];
        yield 'commune corse en capitales' => ['/deputes/Corse-du-Sud-2A/ville_Ajaccio', '/deputes/corse-du-sud-2a/ville_ajaccio'];
    }

    #[DataProvider('redirections')]
    public function testLAncienneAdresseRedirigeEnPermanent(string $ancienne, string $cible): void
    {
        $reponse = self::obtenir($ancienne);

        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $reponse->getStatusCode(), $ancienne);
        self::assertSame($cible, parse_url((string) $reponse->headers->get('Location'), \PHP_URL_PATH), $ancienne);
    }
}
