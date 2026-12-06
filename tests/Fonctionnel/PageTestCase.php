<?php

namespace App\Tests\Fonctionnel;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Socle des tests de pages : un navigateur sans le reverse proxy de
 * public/index.php (le noyau seul), sur le jeu de données de tests/donnees/.
 */
abstract class PageTestCase extends WebTestCase
{
    protected static function navigateur(): KernelBrowser
    {
        static::ensureKernelShutdown();
        $client = static::createClient();
        // Une exception doit sortir telle quelle, pile comprise, et non comme
        // une page 500 dont il faudrait lire le HTML pour trouver la cause.
        $client->catchExceptions(false);

        return $client;
    }

    protected static function obtenir(string $adresse): Response
    {
        $client = self::navigateur();
        $client->request('GET', $adresse);

        return $client->getResponse();
    }
}
