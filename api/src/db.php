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
    // Jamais dans le futur : la fiche resterait en tête de l'accueil.
    $maintenant = (int) (microtime(true) * 1000);
    $ajout = is_numeric($donnees['added'] ?? null) ? min((int) $donnees['added'], $maintenant) : $maintenant;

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

function enregistrerFiche(int $membre, array $fiche): void
{
    db()->prepare('INSERT INTO items (user_id, id, title, type, stars, versions, seasons, image, added)
        VALUES (:user_id, :id, :title, :type, :stars, :versions, :seasons, :image, :added)
        ON DUPLICATE KEY UPDATE title = VALUES(title), type = VALUES(type), stars = VALUES(stars),
            versions = VALUES(versions), seasons = VALUES(seasons), image = VALUES(image)')
        ->execute([
            ...$fiche,
            'user_id' => $membre,
            'versions' => implode(',', $fiche['versions']),
            'seasons' => implode(',', $fiche['seasons']),
        ]);
}

/** Place occupée par un membre. La fiche en cours de modification n'est pas comptée. */
const FICHES_MAX = 1500;
const OCTETS_MAX = 25 * 1024 * 1024;

/** Renvoie pourquoi la fiche ne peut pas être enregistrée par un membre, ou null. */
function refusFiche(int $membre, array $fiche): ?string
{
    // Un lien vers un autre site permettrait de suivre ceux qui consultent la liste.
    $hote = parse_url($fiche['image'], PHP_URL_HOST);
    if (str_starts_with($fiche['image'], 'https://')
        && !in_array($hote, ['upload.wikimedia.org', 'static.tvmaze.com', 's4.anilist.co'], true)) {
        return 'Lien d’image non autorisé : choisis un fichier à la place.';
    }
    $requete = db()->prepare('SELECT COUNT(*) AS nombre, COALESCE(SUM(LENGTH(image)), 0) AS octets
        FROM items WHERE user_id = ? AND id <> ?');
    $requete->execute([$membre, $fiche['id']]);
    ['nombre' => $nombre, 'octets' => $octets] = $requete->fetch();
    if ($nombre >= FICHES_MAX || $octets + strlen($fiche['image']) > OCTETS_MAX) {
        return 'Ta liste a atteint la place maximale.';
    }
    return null;
}

function fichesDe(int $membre): array
{
    $requete = db()->prepare('SELECT id, title, type, stars, versions, seasons, image, added
        FROM items WHERE user_id = ? ORDER BY added DESC');
    $requete->execute([$membre]);
    return array_map(lireFiche(...), $requete->fetchAll());
}

/** Une fiche telle qu'elle sort de la base, remise en forme. MariaDB rend les décimaux en texte. */
function lireFiche(array $f): array
{
    return [
        ...$f,
        'stars' => (float) $f['stars'],
        'versions' => $f['versions'] === '' ? [] : explode(',', $f['versions']),
        'seasons' => $f['seasons'] === '' ? [] : array_map(intval(...), explode(',', $f['seasons'])),
    ];
}
