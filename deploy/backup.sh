#!/usr/bin/env bash
# Sauvegarde la base. Lancé par update.sh : une fois par jour, et avant chaque mise à jour.
#   sudo bash /opt/dejavu/deploy/backup.sh quotidienne
set -euo pipefail
# Les sauvegardes contiennent les mots de passe chiffrés : lisibles par root seulement.
umask 077

main() {
  # Pas de « local » : le nettoyage à la sortie doit encore voir ces variables.
  dossier=${DOSSIER_SAUVEGARDES:-/var/backups/dejavu} genre=${1:-quotidienne} partiel=
  cd "$(dirname "$(readlink -f "$0")")/.."
  mkdir -p "$dossier"

  if [ "$genre" = quotidienne ]; then
    nom="dejavu-$(date +%F).sql.gz"
    [ ! -f "$dossier/$nom" ] || return 0
  else
    nom="dejavu-$(date +%F_%H%M%S)-$genre.sql.gz"
  fi

  # Le fichier n'est gardé que si la sauvegarde est allée jusqu'au bout.
  partiel="$dossier/$nom.partiel"
  trap 'rm -f "$partiel"' EXIT
  docker compose exec -T db sh -c 'exec mariadb-dump --single-transaction -u dejavu -p"$MARIADB_PASSWORD" dejavu' \
    | gzip > "$partiel"
  gzip -dc "$partiel" | tail -n 1 | grep -q 'Dump completed'
  mv "$partiel" "$dossier/$nom"
  echo "Sauvegarde : $dossier/$nom"

  # On garde deux semaines.
  find "$dossier" -maxdepth 1 -name 'dejavu-*.sql.gz' -mtime +14 -delete
}

main "$@"; exit
