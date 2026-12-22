#!/usr/bin/env bash
# Met le site à jour s'il y a un nouveau commit sur « main ». Lancé chaque minute par systemd.
set -euo pipefail
umask 022

# Tout est dans une fonction : la mise à jour peut remplacer ce fichier pendant qu'il tourne.
main() {
  cd "$(dirname "$(readlink -f "$0")")/.."
  git fetch -q origin main
  local cible
  cible=$(git rev-parse origin/main)

  [ "$cible" != "$(cat .git/dejavu-ok 2>/dev/null)" ] || return 0
  # Un commit qui a échoué n'est retenté qu'au bout de 30 minutes.
  if [ "$cible" = "$(cat .git/dejavu-echec 2>/dev/null)" ] && [ -n "$(find .git/dejavu-echec -mmin -30)" ]; then
    return 0
  fi

  git reset -q --hard "$cible"
  # Si la construction échoue, l'ancienne version reste en ligne.
  if docker compose up -d --build --remove-orphans; then
    echo "$cible" > .git/dejavu-ok
    echo "En ligne : $cible"
  else
    echo "$cible" > .git/dejavu-echec
    echo "Échec de la mise à jour vers $cible" >&2
    return 1
  fi
}

main "$@"; exit
