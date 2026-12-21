<?php

namespace App\Tests\Fonctionnel;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Toute route publique en GET a au moins une adresse testée, dans
 * PagesPubliquesTest ou RedirectionsTest. Une route ajoutée sans test fait
 * échouer celui-ci : elle se teste, ou s'écarte ici avec sa raison.
 */
final class RoutesCouvertesTest extends KernelTestCase
{
    /** Espaces réservés à un compte connecté : hors du contrat public. */
    private const PREFIXES_PRIVES = ['/admin', '/dashboard', '/mon-compte', '/_'];

    /** Routes publiques qu'aucun test de page ne couvre, et pourquoi. */
    private const ECARTEES = [
        'apres_connexion' => 'aiguillage après authentification, sans page propre',
        'deconnexion' => 'redirection du pare-feu, sans page propre',
        'inscription_depute' => 'exige un jeton d\'invitation',
        'mot_de_passe_reinitialiser' => 'exige un jeton de réinitialisation',
        'newsletter_modifier' => 'exige l\'adresse d\'un abonné',
        'newsletter_desinscrire' => 'désinscrit en GET : une écriture, pas une page',
        'export_tables_fichier' => 'exige un jeton d\'export ; le manifeste couvre le refus',
        'vote_congres' => 'aucun vote du Congrès en 17e législature, la seule du jeu',
        'vote_congres_explication' => 'aucun vote du Congrès en 17e législature, la seule du jeu',
        'llms_txt' => '404 par construction sur un hôte indexable, servi en préproduction seulement',
        'api_doc' => 'API Platform : /api/deputes couvre la pile',
        'api_genid' => 'API Platform, interne',
        'api_validation_errors' => 'API Platform, interne',
        'api_entrypoint' => 'API Platform : /api/deputes couvre la pile',
        'api_jsonld_context' => 'API Platform, interne',
    ];

    /** Adresses testées hors des deux fournisseurs (PagesPubliquesTest). */
    private const AUTRES_ADRESSES = ['/export/tables'];

    public function testChaqueRoutePubliqueEstCouverte(): void
    {
        $routeur = self::getContainer()->get(RouterInterface::class);
        \assert($routeur instanceof RouterInterface);

        $couvertes = [];
        foreach ($this->adressesTestees() as $adresse) {
            $parametres = $routeur->match((string) parse_url($adresse, \PHP_URL_PATH));
            $couvertes[(string) $parametres['_route']] = true;
        }

        $manquantes = [];
        foreach ($routeur->getRouteCollection() as $nom => $route) {
            if (str_starts_with($nom, '_api_')
                || ([] !== $route->getMethods() && !\in_array('GET', $route->getMethods(), true))
                || array_any(self::PREFIXES_PRIVES, static fn (string $prefixe): bool => str_starts_with($route->getPath(), $prefixe))
                || isset(self::ECARTEES[$nom])) {
                continue;
            }
            if (!isset($couvertes[$nom])) {
                $manquantes[] = $nom.' ('.$route->getPath().')';
            }
        }

        self::assertSame([], $manquantes, 'Routes publiques sans adresse testée.');
        // La mesure du filet, affichée à chaque passage.
        fwrite(\STDERR, sprintf("\nRoutes publiques couvertes : %d (%d écartées avec leur raison).\n", \count($couvertes), \count(self::ECARTEES)));
    }

    /** @return list<string> */
    private function adressesTestees(): array
    {
        $adresses = self::AUTRES_ADRESSES;
        foreach (PagesPubliquesTest::pages() as [$adresse]) {
            $adresses[] = $adresse;
        }
        foreach (RedirectionsTest::redirections() as [$ancienne]) {
            $adresses[] = $ancienne;
        }

        return $adresses;
    }
}
