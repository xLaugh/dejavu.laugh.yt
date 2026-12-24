<?php
// Crée les tables, ou met à niveau une base plus ancienne. Lancé à chaque démarrage du conteneur,
// sans effet si tout est à jour. Chaque étape peut être rejouée si la précédente a été interrompue.
declare(strict_types=1);

require __DIR__ . '/../src/db.php';

/** Nom de colonne => type. Vide si la table n'existe pas. */
function colonnes(string $table): array
{
    $requete = db()->prepare('SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $requete->execute([$table]);
    return $requete->fetchAll(PDO::FETCH_KEY_PAIR);
}

// La base peut démarrer après le site (redémarrage du serveur) : on l'attend une minute.
for ($essai = 1; ; $essai++) {
    try {
        db();
        break;
    } catch (PDOException $erreur) {
        if ($essai === 60) {
            throw $erreur;
        }
        sleep(1);
    }
}

// L'ancien compteur d'essais n'a rien à conserver : il sera recréé.
if (isset(colonnes('essais')['ip'])) {
    db()->exec('DROP TABLE essais');
}

foreach (preg_split('/;\s*$/m', file_get_contents(__DIR__ . '/../src/schema.sql')) as $instruction) {
    if (trim($instruction) !== '') {
        db()->exec($instruction);
    }
}

$items = colonnes('items');

// Demi-étoiles : les notes entières existantes sont conservées telles quelles.
if ($items['stars'] === 'tinyint') {
    db()->exec('ALTER TABLE items MODIFY stars DECIMAL(2, 1) NOT NULL');
    echo "Base mise à niveau : demi-étoiles.\n";
}

if (!isset($items['seasons'])) {
    db()->exec("ALTER TABLE items ADD COLUMN seasons VARCHAR(300) NOT NULL DEFAULT '' AFTER versions");
    echo "Base mise à niveau : saisons.\n";
}

// Plusieurs comptes : le compte unique devient le premier membre et l'administrateur.
if (colonnes('compte')) {
    db()->exec("INSERT IGNORE INTO users (id, pseudo, hash, photo, visibility, a_changer, admin, created)
        SELECT 1, pseudo, hash, photo, 'public', a_changer, 1, UNIX_TIMESTAMP() FROM compte");
}

// Les fiches existantes sont rattachées à ce compte.
if (!isset($items['user_id'])) {
    db()->exec('ALTER TABLE items ADD COLUMN user_id INT UNSIGNED NOT NULL DEFAULT 1 FIRST,
        DROP PRIMARY KEY, ADD PRIMARY KEY (user_id, id)');
}

$lie = db()->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'items' AND CONSTRAINT_NAME = 'items_user'")->fetchColumn();
if (!$lie) {
    db()->exec('ALTER TABLE items ALTER user_id DROP DEFAULT,
        ADD CONSTRAINT items_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
}

// L'ancienne table n'est retirée qu'une fois le compte bien copié.
if (colonnes('compte')) {
    $restant = db()->query('SELECT COUNT(*) FROM compte WHERE id NOT IN (SELECT id FROM users)')->fetchColumn();
    if ($restant) {
        throw new RuntimeException('Le compte existant n’a pas pu être copié.');
    }
    db()->exec('DROP TABLE compte');
    echo "Base mise à niveau : plusieurs comptes.\n";
}
