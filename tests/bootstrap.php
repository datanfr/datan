<?php

use App\Tests\Fonctionnel\JeuDeDonnees;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Les tests fonctionnels vident et rechargent leur base : il ne faut jamais
// qu'une adresse de serveur partagé arrive jusqu'ici. Le nom effectif reçoit le
// suffixe « _test » de config/packages/doctrine.yaml, mais une URL qui viserait
// déjà une base réelle est refusée avant même ce suffixe.
$url = (string) ($_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? '');
// parse_url() rend une adresse IPv6 entre crochets : « [::1] ».
$hote = strtolower((string) parse_url($url, \PHP_URL_HOST));
if (!in_array($hote, ['127.0.0.1', 'localhost', '[::1]'], true)) {
    fwrite(\STDERR, "Tests refusés : DATABASE_URL vise « $hote », pas un serveur local.\n");
    exit(1);
}

// La suite unitaire demandée seule (`--testsuite unitaires`, pas
// `unitaires,fonctionnels`) ne touche aucune base : elle tourne sans MariaDB.
$suites = implode(' ', $_SERVER['argv'] ?? []);
if (!preg_match('/--testsuite[= ]unitaires(?![\w,])/', $suites)) {
    JeuDeDonnees::charger();
}
