#!/usr/bin/env bash
# Pose tdewolff/minify dans var/minify/, après avoir vérifié son empreinte.
#
# Le bundle sait le télécharger, mais il demande d'abord son adresse à l'API
# GitHub, sans jeton : depuis un runner partagé le quota est souvent épuisé et
# tout tombe sur « The release "v2.24.25" does not exist ». L'adresse de
# téléchargement n'est pas soumise à ce quota, et le bundle ne va plus rien
# chercher dès que var/minify/minify est présent.
#
# Il ne vérifie pas non plus ce qu'il télécharge, alors que ce programme écrit
# le CSS et le JS servis au public : une empreinte différente arrête tout.
#
# Changer de version : modifier `version` dans config/packages/sensiolabs_minify.yaml,
# puis EMPREINTE ici, lue dans le checksums.txt de la version chez l'éditeur.
set -euo pipefail

EMPREINTE=936873fe59e57e190706ad0e675190c246d53df0bb2e97de1a663347eec47764

cd "$(dirname "$0")/../.."
version=$(grep -oE "version: '[^']+'" config/packages/sensiolabs_minify.yaml | cut -d"'" -f2) || {
  echo "::error::Version de minify illisible dans config/packages/sensiolabs_minify.yaml : attendu version: 'vX.Y.Z', entre apostrophes." >&2
  exit 1
}
archive=$(mktemp)
trap 'rm -f "$archive"' EXIT

curl -fsSL --retry 3 --retry-delay 5 -o "$archive" \
  "https://github.com/tdewolff/minify/releases/download/${version}/minify_linux_amd64.tar.gz"

obtenue=$(sha256sum "$archive" | cut -d' ' -f1)
if [ "$obtenue" != "$EMPREINTE" ]; then
  echo "::error::Empreinte inattendue pour minify $version : $obtenue. Version changée sans son EMPREINTE, ou fichier remplacé chez l'éditeur." >&2
  exit 1
fi

mkdir -p var/minify
tar -xzf "$archive" -C var/minify minify
chmod +x var/minify/minify
echo "minify $version posé, empreinte vérifiée."
