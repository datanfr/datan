# Jeu de données des tests fonctionnels

`jeu-de-test.sql.gz` remplit la base `datan_symfony_test` : `tests/bootstrap.php`
la reconstruit (migrations, puis ce fichier) dès que le jeu ou la liste des
migrations change, et la laisse en place sinon. La suite unitaire
(`bin/phpunit --testsuite unitaires`) n'en a pas besoin et tourne sans MariaDB.

## Ce qu'il contient

- **Le référentiel de la 17e législature, entier**, tel que le produit
  `app:sync:quotidien --tout` suivi d'`app:calcul:statistiques-deputes` :
  députés, groupes, partis, organes, mandats, commissions, dossiers,
  statistiques et classements précalculés.
- **Une tranche des scrutins** et leurs votes : ceux du 20 novembre 2026 au
  4 décembre 2026, les trois premiers de la législature, et ceux que le code
  cite en dur (`ComportementDepute::VOTES_CLES`, le vote phare de
  `DeputeController`, le décryptage du jeu). Les amendements et les trois
  derniers comptes rendus qui s'y rattachent.
- **`complements.sql`**, posé à la main : ce que l'open data ne publie pas et
  que seule la base de production détient. Les 107 départements (slugs du
  legacy pour les cinq qui diffèrent), cinq communes dont Toulouse et Ajaccio,
  le catalogue des élections, quelques résultats, un décryptage, un article,
  une FAQ, une question de quiz, trois parrainages. **Ces textes et ces
  chiffres sont des gabarits**, pas des données réelles.

La base complète pèse plus d'un gigaoctet ; le jeu, 1,4 Mo compressé.

## Le refaire

```bash
php bin/console doctrine:migrations:migrate -n              # base vierge
php bin/console app:sync:quotidien --tout --env=prod --no-debug
php bin/console app:calcul:statistiques-deputes --env=prod --no-debug
tests/donnees/fabriquer.sh --completer
```

`--completer` modifie la base de développement (il y joue `complements.sql`) :
ne le passer qu'une fois. Les tests de contenu (`ContenuPagesTest`) citent des
chiffres du jeu : un jeu refait sur une autre moisson les fera échouer, et
c'est voulu — on relit alors la page avant de corriger l'attendu.

Le jour où un extrait de la base de production sera disponible, il remplacera
`complements.sql`.
