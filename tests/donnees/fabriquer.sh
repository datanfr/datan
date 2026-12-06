#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# Fabrique tests/donnees/jeu-de-test.sql.gz, le jeu des tests fonctionnels.
#
#   tests/donnees/fabriquer.sh            extrait d'une base déjà complétée
#   tests/donnees/fabriquer.sh --completer  joue d'abord complements.sql
#
# À lancer sur une base de développement fraîchement synchronisée
# (`app:sync:quotidien --tout` puis `app:calcul:statistiques-deputes`, cf.
# README.md §3.B). `--completer` MODIFIE cette base : il y ajoute départements,
# communes, élections et contenu éditorial, et recale `depute.dpt_slug` sur
# les slugs de département — ce que ferait l'import des mandats avec la table
# des départements remplie. Ne pas le jouer deux fois sur la même base.
#
# L'extraction garde tout le référentiel (députés, groupes, mandats,
# statistiques précalculées) et seulement une tranche des scrutins, avec leurs
# votes : les plus récents, et ceux que des pages citent en dur. Le reste de la
# base dépasse le gigaoctet.
#
# Connexion : DATABASE_URL de .env.local, ou les variables DATAN_DB_* ;
# `mariadb-dump` et `mariadb` dans le PATH, ou MARIADB_BIN=<dossier>.
# ---------------------------------------------------------------------------
set -euo pipefail

racine=$(cd "$(dirname "$0")/../.." && pwd)
sortie="$racine/tests/donnees/jeu-de-test.sql.gz"
bin=${MARIADB_BIN:+$MARIADB_BIN/}

hote=${DATAN_DB_HOTE:-127.0.0.1}
port=${DATAN_DB_PORT:-3307}
utilisateur=${DATAN_DB_UTILISATEUR:-datan}
mot_de_passe=${DATAN_DB_MOT_DE_PASSE:-datan}
base=${DATAN_DB_BASE:-datan_symfony}
connexion=(-h "$hote" -P "$port" -u "$utilisateur" "-p$mot_de_passe" --default-character-set=utf8mb4)

if [ "${1:-}" = "--completer" ]; then
    "${bin}mariadb" "${connexion[@]}" "$base" < "$racine/tests/donnees/complements.sql"
fi

# Les scrutins gardés : la quinzaine de novembre-décembre 2026, les trois
# premiers de la législature (pages par année), et ceux que le code cite en
# dur — VOTES_CLES de ComportementDepute, le vote phare de DeputeController,
# le décryptage de complements.sql.
scrutins="(SELECT id FROM scrutin WHERE date_scrutin >= '2026-11-20' OR (legislature = 17 AND numero IN (1, 2, 3, 3260, 3300, 3684, 8280, 8427)))"
comptes_rendus="(SELECT id FROM (SELECT id FROM compte_rendu ORDER BY date_seance DESC, id DESC LIMIT 3) r)"

# Tables à filtrer, et leur filtre (une fonction plutôt qu'un tableau
# associatif : le bash 3.2 de macOS n'en a pas).
filtre() {
    case "$1" in
        scrutin) echo "id IN $scrutins" ;;
        vote | vote_groupe) echo "scrutin_id IN $scrutins" ;;
        amendement) echo "id IN (SELECT amendement_id FROM scrutin WHERE id IN $scrutins)" ;;
        amendement_tag) echo "amendement_id IN (SELECT amendement_id FROM scrutin WHERE id IN $scrutins)" ;;
        compte_rendu) echo "id IN $comptes_rendus" ;;
        cr_section | cr_parole) echo "compte_rendu_id IN $comptes_rendus" ;;
        # Le seul compte du jeu est celui de complements.sql, sans courriel ni mot de passe.
        utilisateur) echo "identifiant = 'redaction' AND email IS NULL AND mot_de_passe = '!'" ;;
    esac
}
# Tables laissées vides : remplies par les migrations, propres à une
# installation (files d'attente, jetons, lots d'IA, suivi de la récupération),
# ou personnelles (abonnés, adresses privées des députés, demandes de compte) :
# le jeu est public, il ne doit rien emporter d'une base de production.
ignorees=" doctrine_migration_versions messenger_messages jeton_export lot_ia lot_ia_element recuperation_legacy reinitialisation_mot_de_passe jeu_de_test_empreinte newsletter contact_depute demande_compte_depute "

tables=$("${bin}mariadb" "${connexion[@]}" -N "$base" -e \
    "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name")

temporaire=$(mktemp)
trap 'rm -f "$temporaire"' EXIT
{
    echo "-- Jeu de données des tests fonctionnels : tests/donnees/README.md."
    echo "-- Fabriqué par tests/donnees/fabriquer.sh, ne pas éditer à la main."
    echo "SET NAMES utf8mb4;"
} > "$temporaire"

for table in $tables; do
    case "$ignorees" in *" $table "*) continue ;; esac
    condition=$(filtre "$table")
    # Ordre des clés primaires : deux fabrications de la même base donnent le
    # même fichier, et un diff ne montre que ce qui a changé.
    "${bin}mariadb-dump" "${connexion[@]}" --no-create-info --skip-triggers --compact \
        --single-transaction --order-by-primary --skip-tz-utc --net-buffer-length=65536 \
        ${condition:+"--where=$condition"} "$base" "$table" >> "$temporaire"
done

gzip -9 -n -c "$temporaire" > "$sortie"
echo "$(basename "$sortie") : $(du -h "$sortie" | cut -f1), $(grep -c '^INSERT' "$temporaire") instructions INSERT."
