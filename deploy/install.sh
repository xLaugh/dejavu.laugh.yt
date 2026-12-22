#!/usr/bin/env bash
# Installation de Déjà Vu sur Debian 12, à lancer une fois :  sudo bash install.sh
set -euo pipefail
# Les fichiers copiés dans l'image doivent rester lisibles par le serveur web.
umask 022

DEPOT=https://github.com/xLaugh/dejavu.laugh.yt.git
DOSSIER=/opt/dejavu

arreter() { echo "$1" >&2; exit 1; }

installer_docker() {
  docker compose version >/dev/null 2>&1 && return
  # On ne remplace pas une installation de Docker existante sans toi.
  command -v docker >/dev/null && arreter "Docker est là mais pas « docker compose » : installe le plugin Compose, puis relance."
  install -m 0755 -d /etc/apt/keyrings
  curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
  chmod a+r /etc/apt/keyrings/docker.asc
  . /etc/os-release
  echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian $VERSION_CODENAME stable" \
    > /etc/apt/sources.list.d/docker.list
  apt-get update
  apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
}

creer_env() {
  local domaine mdp caddy=oui
  read -rp "Nom de domaine [dejavu.laugh.yt] : " domaine
  domaine=${domaine:-dejavu.laugh.yt}
  read -rsp "Mot de passe de départ du compte laugh (10 caractères minimum, invisible) : " mdp
  echo
  [ "${#mdp}" -ge 10 ] || arreter "Mot de passe trop court."
  [[ "$mdp" != *"'"* ]] || arreter "Pas d'apostrophe dans le mot de passe de départ."
  # Un serveur web occupe déjà le 80 ou le 443 : on le laisse en place.
  if ss -ltnH '( sport = :80 or sport = :443 )' | grep -q .; then caddy=non; fi

  (
    umask 077
    {
      echo "DB_PASSWORD=$(openssl rand -hex 24)"
      echo "MOT_DE_PASSE_INITIAL='$mdp'"
      echo "DOMAINE=$domaine"
      echo "COMPOSE_FILE=compose.yaml:compose.prod.yaml"
      if [ "$caddy" = oui ]; then echo "COMPOSE_PROFILES=caddy"; fi
    } > .env
  )
}

main() {
  [ "$(id -u)" = 0 ] || arreter "Lance ce script avec sudo."
  apt-get update
  apt-get install -y ca-certificates curl git openssl iproute2
  installer_docker

  [ -d "$DOSSIER/.git" ] || git clone -q "$DEPOT" "$DOSSIER"
  cd "$DOSSIER"
  [ -f .env ] || creer_env

  docker compose up -d --build
  git rev-parse HEAD > .git/dejavu-ok

  cp deploy/dejavu-deploy.service deploy/dejavu-deploy.timer /etc/systemd/system/
  systemctl daemon-reload
  systemctl enable --now dejavu-deploy.timer

  echo
  echo "Installé. Les nouveaux commits de « main » seront mis en ligne en une à deux minutes."
  if grep -q '^COMPOSE_PROFILES=caddy' .env; then
    echo "Site : https://$(grep '^DOMAINE=' .env | cut -d= -f2)  (le DNS doit pointer vers ce serveur)"
  else
    echo "Les ports 80/443 sont déjà pris : branche ton serveur web sur http://127.0.0.1:4321"
    echo "Exemple nginx : deploy/nginx.conf"
  fi
}

main "$@"
