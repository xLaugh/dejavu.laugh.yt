# Déjà Vu

Liste publique des films, séries et animes regardés.
Vue 3 + Tailwind 4, API Slim 4 (PHP 8.6), MariaDB 12.3.

## Lancer (Docker Desktop démarré)

Une seule fois : copier `.env.example` en `.env`, y mettre un long mot de passe pour la base
et un mot de passe de départ pour le compte `laugh`.

    docker compose up -d --build

Le site est sur http://localhost:4321. Le mot de passe de départ doit être remplacé à la première connexion.
Mot de passe oublié : `docker compose exec deja-vu php bin/compte.php`.

## Sauvegarder la base

    docker compose exec db sh -c 'mariadb-dump -u dejavu -p$MARIADB_PASSWORD dejavu > /tmp/sauvegarde.sql'
    docker compose cp db:/tmp/sauvegarde.sql sauvegarde.sql

`docker compose down` garde les données. `docker compose down -v` les efface.

## Dossiers

- `frontend/` : interface Vue (`npm run dev` pour développer, avec les conteneurs lancés)
- `api/` : API Slim
- `docker/` : configuration Apache et schéma de la base
- `test/` : `docker compose build` puis `node --test test/api.test.mjs`

## Mise en ligne

Placer le conteneur derrière un proxy HTTPS et mettre `PROXY: "1"` dans `compose.yaml`.
