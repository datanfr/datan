#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# Mise en ligne d'une version, côté serveur. Lancé par le workflow
# « Déploiement » une fois l'artefact déposé dans $RACINE/depot/ :
#
#   bash ~/symfony.datan.fr/depot/bin/deployer.sh <identifiant>
#
# Variables facultatives : PHP_BIN (chemin d'un PHP ≥ 8.4, sinon détecté),
# CONSERVER (versions gardées, 3 par défaut).
#
# Tout ce qui peut échouer se passe AVANT la bascule, dans un répertoire que
# personne ne sert : dépendances de plateforme, conteneur compilé, migrations.
# La bascule elle-même est un `mv` de lien symbolique, atomique. Une version
# ratée est effacée, et le site continue de servir la précédente.
#
# Ce que la bascule ne règle pas : les migrations, elles, sont déjà passées.
# L'ancienne version sert donc quelques secondes sur le nouveau schéma — comme
# avec tout déploiement à base unique. Une migration qui supprime une colonne
# encore lue se fait en deux temps.
# ---------------------------------------------------------------------------
set -euo pipefail

RACINE=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
# shellcheck source=bin/serveur-commun.sh
source "$RACINE/depot/bin/serveur-commun.sh"

ID=${1:?Usage : deployer.sh <identifiant de version>}
DEPOT=$RACINE/depot
PARTAGE=$RACINE/shared
CIBLE=$RACINE/releases/$ID
CONSERVER=${CONSERVER:-3}

export APP_ENV=prod APP_DEBUG=0

# Ce qui doit survivre d'une version à l'autre. Les portraits carrés WebP sont
# téléchargés s'ils manquent dans public/ (ImportPhotosCommand) : sans ce lien,
# une version neuve oublierait les photos déjà publiées. Les professions de foi
# sont des PDF déposés à la main, jamais dans Git.
#
# `deputes_original`, `deputes_nobg` et `deputes_nobg_webp` viennent du legacy
# (`daily.php`, remove.bg), recopiés de ~/public_html le 16/11/2026. `deputes_webp`
# contient aussi ces anciennes images, puis les portraits carrés téléchargés
# par notre sync pour les députés en exercice. Ces dossiers sont partagés entre
# versions : les adresses des fichiers déjà publiés ne changent pas.
#
# `opendata` reçoit les CSV d'`app:opendata:publier`, dont l'adresse est
# publique depuis 2021 : une version neuve ne doit pas les faire disparaître
# jusqu'au prochain passage de la commande.
#
# `var/exports` porte l'image CSV des tables (`app:export:tables`), servie aux
# porteurs d'un jeton : même raison, une version neuve répondrait 503 jusqu'au
# lendemain matin.
DOSSIERS_PARTAGES=(
  var/log
  var/tricoteuses
  var/exports
  public/assets/imgs/deputes_webp
  public/assets/imgs/deputes_original
  public/assets/imgs/deputes_nobg
  public/assets/imgs/deputes_nobg_webp
  public/assets/data/professions
  public/assets/opendata
)
# Le journal du scraper retient les pages vues sans résultat : le perdre à
# chaque version ferait redemander à assemblee-nationale.fr ce qu'on sait vide.
FICHIERS_PARTAGES=(
  var/scraper-scrutins.json
)

bascule=0
nettoyer_si_echec() {
  if [[ $bascule -eq 0 && -d "$CIBLE" ]]; then
    printf '!! Échec avant la bascule : version %s effacée, le site sert toujours la précédente.\n' "$ID" >&2
    rm -rf "$CIBLE"
  fi
}
trap nettoyer_si_echec EXIT

etape "PHP"
PHP=$(preparer_php)
echo "   → $PHP"

etape "Préalables"
[[ -f "$RACINE/.env.local" ]] \
  || echec "$RACINE/.env.local manquant : APP_SECRET, DATABASE_URL, DEFAULT_URI… (DEPLOIEMENT.md, « Amorçage »)."

# Vider var/cache/prod sous une commande en cours la fait échouer sans message
# exploitable (CLAUDE.md). Chaque version a son propre var/cache, mais la
# bascule interrompt le worker et les migrations écrivent dans les tables que
# le sync remplit : on refuse plutôt que de casser la moisson du jour.
if ps -u "$(id -un)" -o args= 2>/dev/null | grep -q '[a]pp:sync:quotidien'; then
  echec "Synchronisation quotidienne en cours. Relancer le déploiement une fois finie."
fi

etape "Version $ID"
mkdir -p "$RACINE/releases"
# Liens durs : quelques secondes pour 20 000 fichiers, et presque rien sur le
# disque. Sans danger, car rsync remplace un fichier modifié par un nouveau
# (fichier temporaire puis renommage) au lieu de le réécrire sur place : la
# version figée garde l'ancien contenu.
cp -al "$DEPOT" "$CIBLE" 2>/dev/null || { rm -rf "$CIBLE"; cp -a "$DEPOT" "$CIBLE"; }

mkdir -p "$CIBLE/var"
for chemin in "${DOSSIERS_PARTAGES[@]}"; do
  mkdir -p "$PARTAGE/$chemin" "$(dirname "$CIBLE/$chemin")"
  rm -rf "${CIBLE:?}/$chemin"
  ln -s "$PARTAGE/$chemin" "$CIBLE/$chemin"
done
for chemin in "${FICHIERS_PARTAGES[@]}"; do
  mkdir -p "$(dirname "$PARTAGE/$chemin")" "$(dirname "$CIBLE/$chemin")"
  rm -f "$CIBLE/$chemin"
  ln -s "$PARTAGE/$chemin" "$CIBLE/$chemin"
done
# Symfony lit .env.local à la racine du projet, c'est-à-dire de la version.
ln -sfn "$RACINE/.env.local" "$CIBLE/.env.local"

etape "Plateforme"
# Le contrôle de Composer (vendor/composer/platform_check.php) s'exécute au
# chargement de l'autoloader : c'est lui qui dira, par exemple, qu'une
# extension déclarée manque.
"$PHP" -r 'require $argv[1];' "$CIBLE/vendor/autoload.php"

# Un serverVersion qui ment fait générer à Doctrine du DDL que le serveur
# refuse — c'est ainsi qu'une restauration s'est arrêtée sur
# `utf8mb4_uca1400_ai_ci` (CLAUDE.md, DEPLOIEMENT.md §4). On compare à ce que
# la base répond avant de lancer la moindre migration.
"$PHP" /dev/stdin "$CIBLE" <<'PHP'
<?php
require $argv[1] . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv($argv[1] . '/.env');

$url = $_SERVER['DATABASE_URL'] ?? '';
parse_str((string) parse_url($url, PHP_URL_QUERY), $requete);
$declaree = (string) ($requete['serverVersion'] ?? '');
try {
    $reelle = (string) Doctrine\DBAL\DriverManager::getConnection((new Doctrine\DBAL\Tools\DsnParser())->parse($url))
        ->fetchOne('SELECT VERSION()');
} catch (Throwable $e) {
    fwrite(STDERR, '!! Base injoignable avec le DATABASE_URL de ~/symfony.datan.fr/.env.local : ' . $e->getMessage() . "\n");
    exit(1);
}

preg_match('/^(\d+\.\d+)\.(\d+)/', $declaree, $d);
preg_match('/^(\d+\.\d+)\.(\d+)/', $reelle, $r);
printf("   base : %s (serverVersion déclaré : %s)\n", $reelle, $declaree ?: 'aucun');
if (!$d || !$r || $d[1] !== $r[1]) {
    fwrite(STDERR, "!! serverVersion de DATABASE_URL à corriger dans ~/symfony.datan.fr/.env.local : la base est en $reelle.\n");
    exit(1);
}
if ($d[2] !== $r[2]) {
    echo "   (correctif différent : sans effet sur le DDL, mais à réaligner)\n";
}
PHP

etape "Conteneur et cache"
"$PHP" "$CIBLE/bin/console" cache:warmup --no-ansi

etape "Migrations"
"$PHP" "$CIBLE/bin/console" doctrine:migrations:migrate --no-interaction --allow-no-migration --no-ansi

etape "Bascule"
if [[ -L "$RACINE/current" ]]; then
  # Le worker en cours lit son signal d'arrêt dans le cache.app de SA version :
  # c'est donc l'ancienne console qu'il faut appeler. Il finit son message et
  # sort ; le cron des courriels le relance sur la nouvelle au passage suivant.
  "$PHP" "$RACINE/current/bin/console" messenger:stop-workers --no-ansi || true
elif [[ -e "$RACINE/current" ]]; then
  # cPanel crée la racine web du sous-domaine s'il ne la trouve pas : un vrai
  # dossier current/ empêcherait la bascule. Écarté, jamais effacé.
  mv "$RACINE/current" "$RACINE/current.avant-$(date +%Y%m%d-%H%M%S)"
fi
ln -sfn "releases/$ID" "$RACINE/current.nouveau"
mv -Tf "$RACINE/current.nouveau" "$RACINE/current"
bascule=1
echo "   current → releases/$ID"
# Sans quoi OPcache continue de servir l'ancienne version (cf. relancer_lsphp).
relancer_lsphp "$(trouver_php)"

# La racine web du sous-domaine est ~/symfony.datan.fr/public : un lien fixe
# vers current/public, posé une fois. Seul `current` change à chaque version,
# la bascule reste donc un unique `mv`. Un vrai dossier public/ (créé par
# cPanel, ou reste d'un ancien clone) est écarté, jamais effacé.
if [[ ! -L "$RACINE/public" ]]; then
  [[ -e "$RACINE/public" ]] && mv "$RACINE/public" "$RACINE/public.avant-$(date +%Y%m%d-%H%M%S)"
  ln -s current/public "$RACINE/public"
  echo "   public → current/public"
fi

etape "Ménage"
# Rien ne s'efface ici : on déplace dans une corbeille, et l'effacement part en
# arrière-plan. Un `rm -rf` de dizaines de milliers de petits fichiers (un
# magasin de cache HTTP après une journée en ligne) est bridé par les limites
# d'entrées-sorties de CloudLinux : 1 min 42 le 28/11, 44 min le 29/11, autant
# de minutes où le workflow attendait une version déjà en ligne, et où l'effacement
# disputait le disque au site et au réchauffage. Un `mv` dans le même système
# de fichiers est un simple renommage, instantané.
CORBEILLE=$RACINE/corbeille
mkdir -p "$CORBEILLE"
jeter() {
  mv "$1" "$CORBEILLE/$(date +%Y%m%d-%H%M%S)-$$-$2"
}

# Trois versions au moins : PHP garde en cache la résolution des liens
# symboliques (realpath_cache_ttl, 120 s par défaut), si bien que des requêtes
# arrivent encore sur l'ancienne version juste après la bascule. Elle doit être
# encore là, intacte.
ls -1 "$RACINE/releases" | sort | head -n "-$CONSERVER" | while read -r ancienne; do
  if [[ "$ancienne" != "$ID" ]]; then
    jeter "$RACINE/releases/$ancienne" "$ancienne"
    echo "   - $ancienne"
  fi
done

# Une version gardée ne sert plus de pages : son cache HTTP n'a plus de
# lecteur. Il pesait 1,5 Go par version au 16/11/2026, et bien davantage depuis
# que le magasin des pages figées ne se vide presque plus. On l'efface, sauf
# pour les deux plus récentes : la nouvelle, et la précédente, qui reçoit
# encore des requêtes pendant deux minutes (cf. ci-dessus).
ls -1 "$RACINE/releases" | sort | head -n -2 | while read -r ancienne; do
  for magasin in http_cache http_cache_fige; do
    if [[ -d "$RACINE/releases/$ancienne/var/cache/prod/$magasin" ]]; then
      jeter "$RACINE/releases/$ancienne/var/cache/prod/$magasin" "$ancienne-$magasin"
      echo "   - cache HTTP de $ancienne ($magasin)"
    fi
  done
done

# L'effacement, au plus bas des priorités processeur et disque (`ionice -c 3` :
# seulement quand le disque est libre, s'il existe sur la machine). `flock` sans
# `-n` : un déploiement rapproché attend que le précédent ait vidé la corbeille,
# puis efface ce qui s'y est ajouté. `find -mindepth 1` plutôt qu'un glob : rien
# n'est jamais effacé hors de la corbeille, même vide. Détaché comme le
# réchauffage, pour ne pas retenir la session SSH.
BASSE_PRIORITE=(nice -n 19)
command -v ionice > /dev/null && BASSE_PRIORITE+=(ionice -c 3)
nohup flock "$PARTAGE/var/corbeille.lock" "${BASSE_PRIORITE[@]}" sh -c \
  'echo "== $(date) : $(ls -1 "$1" | wc -l) élément(s) à effacer"; find "$1" -mindepth 1 -maxdepth 1 -exec rm -rf {} +; echo "== $(date) : corbeille vide"' \
  _ "${CORBEILLE:?}" >> "$PARTAGE/var/log/corbeille.log" 2>&1 < /dev/null &
echo "   effacement en arrière-plan (var/log/corbeille.log)"

etape "Réchauffage du cache HTTP (arrière-plan, var/log/rechauffage.log)"
# Le magasin du cache HTTP vit sous var/cache : la nouvelle version part à
# froid. Le réchauffage dure une quinzaine de minutes et ne doit pas retenir le
# workflow — d'où le détachement complet de la session SSH.
cd "$RACINE/current"
nohup "$PHP" bin/console app:cache:rechauffer --sans-purge --no-ansi \
  >> var/log/rechauffage.log 2>&1 < /dev/null &

echo
echo "✓ Version $ID en ligne"
