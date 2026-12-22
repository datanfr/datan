#!/usr/bin/env bash
# Contrôle final d'un déploiement : la page d'accueil répond 200, en PHP exécuté.
#
# Variables requises : URL_PUBLIQUE (https://datan.fr), CPANEL_SERVER.
# Optionnelle : ATTENTE_MAX, secondes laissées au site pour revenir d'un 503.
#
# La bascule arrête les processus PHP (relancer_lsphp, bin/serveur-commun.sh) et
# le site peut répondre 503 en attendant leur relance : deux fois sur seize
# déploiements, les deux le 22/12/2026, cinq secondes après l'arrêt. Cause non
# établie, faute d'accès aux journaux de LiteSpeed. On attend donc le retour du
# site sans cacher la coupure : sa durée et l'origine du 503 sont affichées. Tout
# autre code échoue aussitôt, comme un 503 qui dure.
set -euo pipefail

ATTENTE_MAX=${ATTENTE_MAX:-60}
hote=$(printf '%s' "$URL_PUBLIQUE" | sed -E 's|^https?://([^/:]+).*|\1|')
page=$(mktemp)
trap 'rm -f "$page"' EXIT

# Le serveur est interrogé directement, sous le nom public : datan.fr est
# derrière Cloudflare, qui peut opposer un défi à un runner et ferait échouer le
# contrôle sans que le site y soit pour rien. On vérifie au passage le
# certificat que présente l'origine.
interroger() {
  local erreur=0
  entetes=$(curl -s -D - -o "$page" --max-time 30 --connect-to "$hote:443:$CPANEL_SERVER:443" "$URL_PUBLIQUE/") || erreur=$?
  if [ "$erreur" -ne 0 ]; then
    echo "!! $URL_PUBLIQUE injoignable sur $CPANEL_SERVER (code curl $erreur) : 60 = certificat refusé, 6 ou 7 = hôte introuvable ou fermé, 28 = pas de réponse en 30 s."
    exit 1
  fi
  code=$(printf '%s' "$entetes" | awk 'NR==1 {print $2}')
}

interroger
debut=$SECONDS
if [ "$code" = 503 ]; then
  # De quoi savoir qui répond : LiteSpeed ou l'application.
  echo "HTTP 503 sur $URL_PUBLIQUE à $(date -u +%H:%M:%S) UTC, on attend jusqu'à $ATTENTE_MAX s."
  printf '%s\n' "$entetes" | tr -d '\r' | grep -iE '^(server|retry-after|content-type|content-length|x-powered-by):' | sed 's/^/   /' || true
  echo "   titre : $(tr '\n' ' ' < "$page" | grep -oiE '<title>[^<]*' | head -1 | cut -c8-120 || true)"
  while [ "$code" = 503 ] && [ $((SECONDS - debut)) -lt "$ATTENTE_MAX" ]; do
    sleep 1
    interroger
  done
  [ "$code" != 503 ] && echo "::warning::$hote a répondu 503 pendant au moins $((SECONDS - debut)) s après la bascule."
fi

echo "HTTP $code sur $URL_PUBLIQUE"
case "$code" in
  200) ;;
  500) echo "!! 500 : si le sous-domaine tourne encore en PHP 7.4, le contrôle de plateforme de Composer refuse de démarrer. Vérifier la ligne AddHandler … php84 de public/.htaccess."; exit 1 ;;
  503) echo "!! Toujours 503 après $ATTENTE_MAX s : le site ne revient pas. Voir les journaux de LiteSpeed."; exit 1 ;;
  *) exit 1 ;;
esac

# Un handler PHP inconnu de LiteSpeed ne lève aucune erreur : il sert index.php
# en clair, avec un 200 (public/.htaccess, en-tête).
if grep -q '<?php' "$page"; then
  echo "!! Le serveur rend le code PHP au lieu de l'exécuter : handler de public/.htaccess non reconnu."
  exit 1
fi

if [ "$hote" != "datan.fr" ] && [ "$hote" != "www.datan.fr" ]; then
  printf '%s' "$entetes" | grep -qi '^x-robots-tag:.*noindex' \
    || { echo "!! $hote est indexable : l'ajouter à Indexation::HOTES_NON_INDEXABLES."; exit 1; }
  echo "X-Robots-Tag noindex présent."
fi
