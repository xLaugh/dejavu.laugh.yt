<?php
declare(strict_types=1);

/** Dossier des sessions. */
function dossierDonnees(): string
{
    return getenv('DATA_DIR') ?: '/var/www/data';
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= new PDO(
        'mysql:host=' . (getenv('DB_HOST') ?: 'db') . ';dbname=dejavu;charset=utf8mb4',
        'dejavu',
        (string) getenv('DB_PASSWORD'),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ],
    );
}

function imageValide(mixed $image): string
{
    return is_string($image) && preg_match('#^(https://|data:image/(jpeg|png|webp);base64,)#', $image) ? $image : '';
}

/** Ne garde que les champs attendus. Renvoie null si le titre ou la catégorie manque. */
function nettoyerFiche(string $id, array $donnees): ?array
{
    $titre = is_string($donnees['title'] ?? null) ? mb_substr(trim($donnees['title']), 0, 200) : '';
    $type = $donnees['type'] ?? null;
    if ($id === '' || $titre === '' || !in_array($type, ['anime', 'serie', 'film'], true)) {
        return null;
    }
    $versions = is_array($donnees['versions'] ?? null) ? $donnees['versions'] : [];
    // Arrondi à la demi-étoile.
    $etoiles = is_numeric($donnees['stars'] ?? null) ? round((float) $donnees['stars'] * 2) / 2 : 0.0;
    $ajout = is_numeric($donnees['added'] ?? null) ? (int) $donnees['added'] : (int) (microtime(true) * 1000);

    // Saisons regardées : numéros de 1 à 99, sans doublon. Un film n'en a pas.
    $saisons = [];
    if ($type !== 'film' && is_array($donnees['seasons'] ?? null)) {
        $saisons = array_values(array_unique(array_filter($donnees['seasons'], fn ($s) => is_int($s) && $s >= 1 && $s <= 99)));
        sort($saisons);
    }

    return [
        'id' => $id,
        'title' => $titre,
        'type' => $type,
        'stars' => min(5.0, max(0.0, $etoiles)),
        'versions' => array_values(array_filter(['VF', 'VOSTFR', 'VO'], fn ($v) => in_array($v, $versions, true))),
        'seasons' => $saisons,
        'image' => imageValide($donnees['image'] ?? ''),
        'added' => $ajout,
    ];
}

function enregistrerFiche(array $fiche): void
{
    db()->prepare('INSERT INTO items (id, title, type, stars, versions, seasons, image, added)
        VALUES (:id, :title, :type, :stars, :versions, :seasons, :image, :added)
        ON DUPLICATE KEY UPDATE title = VALUES(title), type = VALUES(type), stars = VALUES(stars),
            versions = VALUES(versions), seasons = VALUES(seasons), image = VALUES(image)')
        ->execute([
            ...$fiche,
            'versions' => implode(',', $fiche['versions']),
            'seasons' => implode(',', $fiche['seasons']),
        ]);
}

function toutesLesFiches(): array
{
    return array_map(
        // MariaDB rend les décimaux en texte.
        fn (array $f) => [
            ...$f,
            'stars' => (float) $f['stars'],
            'versions' => $f['versions'] === '' ? [] : explode(',', $f['versions']),
            'seasons' => $f['seasons'] === '' ? [] : array_map(intval(...), explode(',', $f['seasons'])),
        ],
        db()->query('SELECT * FROM items ORDER BY added DESC')->fetchAll(),
    );
}
