# Déjà Vu

Chacun tient la liste des films, séries et animes qu’il a regardés, et choisit qui la voit
(tout le monde, ses amis, ou lui seul). L’inscription se fait sur invitation.
Vue 3 + Tailwind 4, API Slim 4 (PHP 8.6), MariaDB 12.3.

## Lancer (Docker Desktop démarré)

Une seule fois : copier `.env.example` en `.env`, y mettre un long mot de passe pour la base
et un mot de passe de départ pour le compte `laugh`.

    docker compose up -d --build

Le site est sur http://localhost:4321. Le mot de passe de départ doit être remplacé à la première connexion.

Le compte `laugh` administre le site : depuis son menu, « Administration » crée les liens d’invitation,
répare un mot de passe oublié et supprime un compte ou une photo. Si c’est son propre mot de passe qui
est perdu : `docker compose exec deja-vu php bin/compte.php`.

## Application sur le téléphone

Sur Android, ouvrir le site dans Chrome puis « Installer l’application » (bouton de l’accueil ou menu).
Sur iPhone : Safari, bouton Partager, « Sur l’écran d’accueil ». L’installation demande le site en HTTPS.

## Sauvegardes

Sur le serveur, la base est copiée chaque jour et avant chaque mise à jour dans `/var/backups/dejavu`
(deux semaines gardées). Si le serveur disparaît, ces copies aussi : en télécharger une de temps en temps.

Restaurer (remplace le contenu actuel de la base) :

    cd /opt/dejavu
    gunzip -c /var/backups/dejavu/NOM.sql.gz | sudo docker compose exec -T db sh -c 'mariadb -u dejavu -p"$MARIADB_PASSWORD" dejavu'

Sur le PC :

    docker compose exec db sh -c 'mariadb-dump -u dejavu -p$MARIADB_PASSWORD dejavu > /tmp/sauvegarde.sql'
    docker compose cp db:/tmp/sauvegarde.sql sauvegarde.sql

`docker compose down` garde les données. `docker compose down -v` les efface.

## Dossiers

- `frontend/` : interface Vue (`npm run dev` pour développer, avec les conteneurs lancés)
- `api/` : API Slim
- `docker/` : configuration Apache et schéma de la base
- `test/` : `docker compose build` puis `node --test test/api.test.mjs`

## Mise en ligne (Debian 12)

Faire pointer le DNS du domaine vers le serveur, puis sur le serveur :

    curl -fsSLO https://raw.githubusercontent.com/xLaugh/dejavu.laugh.yt/main/deploy/install.sh
    sudo bash install.sh

Ensuite, chaque commit poussé sur `main` est mis en ligne en une à deux minutes
(`systemd` : `dejavu-deploy.timer`, journal avec `journalctl -u dejavu-deploy`).

Sous Windows, `powershell -ExecutionPolicy Bypass -File .\auto-push.ps1` envoie les modifications tout seul.

Les tables sont décrites dans `api/src/schema.sql`. Pour modifier une table existante, ajouter la mise à
niveau dans `api/bin/migrer.php`, lancé à chaque démarrage du site.
