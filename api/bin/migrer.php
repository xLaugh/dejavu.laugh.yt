<?php
// Met à niveau une base déjà créée. Lancé à chaque démarrage du conteneur, sans effet si tout est à jour.
declare(strict_types=1);

require __DIR__ . '/../src/db.php';

// La base peut démarrer après le site (redémarrage du serveur) : on l'attend une minute.
for ($essai = 1; ; $essai++) {
    try {
        // Nom de colonne => type.
        $colonnes = db()->query("SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'items'")->fetchAll(PDO::FETCH_KEY_PAIR);
        break;
    } catch (PDOException $erreur) {
        if ($essai === 60) {
            throw $erreur;
        }
        sleep(1);
    }
}

// Demi-étoiles : les notes entières existantes sont conservées telles quelles.
if (($colonnes['stars'] ?? '') === 'tinyint') {
    db()->exec('ALTER TABLE items MODIFY stars DECIMAL(2, 1) NOT NULL');
    echo "Base mise à niveau : demi-étoiles.\n";
}

if ($colonnes && !isset($colonnes['seasons'])) {
    db()->exec("ALTER TABLE items ADD COLUMN seasons VARCHAR(300) NOT NULL DEFAULT '' AFTER versions");
    echo "Base mise à niveau : saisons.\n";
}
