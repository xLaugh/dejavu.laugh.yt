<?php
declare(strict_types=1);

const DUREE_SESSION = 30 * 24 * 3600;
const PSEUDO_PAR_DEFAUT = 'laugh';

function derriereProxy(): bool
{
    return getenv('PROXY') === '1';
}

function membreParId(int $id): ?array
{
    $requete = db()->prepare('SELECT * FROM users WHERE id = ?');
    $requete->execute([$id]);
    return $requete->fetch() ?: null;
}

/** La recherche ignore les majuscules et les accents. */
function membreParPseudo(string $pseudo): ?array
{
    $requete = db()->prepare('SELECT * FROM users WHERE pseudo = ?');
    $requete->execute([trim($pseudo)]);
    return $requete->fetch() ?: null;
}

function administrateur(): ?array
{
    return db()->query('SELECT * FROM users WHERE admin = 1 ORDER BY id LIMIT 1')->fetch() ?: null;
}

/** Renvoie l'identifiant du nouveau membre. Lève une PDOException si le pseudo est pris. */
function creerMembre(string $pseudo, string $motDePasse, bool $admin = false, string $visibilite = 'amis', bool $aChanger = false): int
{
    db()->prepare('INSERT INTO users (pseudo, hash, admin, visibility, a_changer, created) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$pseudo, password_hash($motDePasse, PASSWORD_DEFAULT), (int) $admin, $visibilite, (int) $aChanger, time()]);
    return (int) db()->lastInsertId();
}

function definirMotDePasse(int $membre, string $motDePasse, bool $aChanger = false): void
{
    db()->prepare('UPDATE users SET hash = ?, a_changer = ? WHERE id = ?')
        ->execute([password_hash($motDePasse, PASSWORD_DEFAULT), (int) $aChanger, $membre]);
}

/** Au premier usage, crée le compte administrateur avec le mot de passe de départ du fichier .env. */
function creerCompteInitial(): void
{
    $motDePasse = (string) getenv('MOT_DE_PASSE_INITIAL');
    if ($motDePasse !== '' && !db()->query('SELECT 1 FROM users LIMIT 1')->fetchColumn()) {
        try {
            creerMembre(PSEUDO_PAR_DEFAUT, $motDePasse, true, 'public', true);
        } catch (PDOException $erreur) {
            // Deux premières visites en même temps : l'autre l'a créé.
            if ($erreur->getCode() !== '23000') {
                throw $erreur;
            }
        }
    }
}

/** Pour un nouveau pseudo. Il sert aussi d'adresse (/u/pseudo), d'où les caractères simples. */
function erreurPseudo(string $pseudo): ?string
{
    if (!preg_match('/^[A-Za-z0-9_-]{3,20}$/D', $pseudo)) {
        return 'Pseudo : 3 à 20 caractères, lettres sans accent, chiffres, « - » ou « _ ».';
    }
    if (in_array(strtolower($pseudo), ['admin', 'administrateur', 'moderateur', 'dejavu'], true)) {
        return 'Ce pseudo est réservé.';
    }
    return null;
}

/** Renvoie ce qui ne va pas, ou null si le mot de passe convient. */
function erreurMotDePasse(string $motDePasse): ?string
{
    if (mb_strlen($motDePasse) < 10) {
        return 'Mot de passe trop court (10 caractères minimum).';
    }
    // Au-delà de 72 octets, le chiffrement ignorerait la fin.
    if (strlen($motDePasse) > 72) {
        return 'Mot de passe trop long (72 caractères maximum).';
    }
    return null;
}

function ouvrirSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $dossier = dossierDonnees() . '/sessions';
    if (!is_dir($dossier)) {
        mkdir($dossier, 0700, true);
    }
    $https = derriereProxy() && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_start([
        'save_path' => $dossier,
        'name' => 'dv',
        'gc_maxlifetime' => DUREE_SESSION,
        'gc_probability' => 1,
        'gc_divisor' => 100,
        'use_strict_mode' => true,
        'cookie_lifetime' => DUREE_SESSION,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'cookie_secure' => $https,
        'cache_limiter' => '',
    ]);
}

/** Ouvre la session d'un membre, à la connexion ou après un changement de mot de passe. */
function identifier(array $membre): void
{
    ouvrirSession();
    session_regenerate_id(true);
    $_SESSION = ['uid' => $membre['id'], 'hash' => $membre['hash']];
}

/** Le membre connecté, ou null. */
function moi(): ?array
{
    // Pas de cookie, pas de session : un visiteur ne crée aucun fichier sur le serveur.
    if (!isset($_COOKIE['dv'])) {
        return null;
    }
    ouvrirSession();
    // Un cookie inventé ou périmé ne doit pas laisser de fichier de session derrière lui.
    if (!isset($_SESSION['uid'], $_SESSION['hash'])) {
        session_destroy();
        return null;
    }
    $membre = membreParId((int) $_SESSION['uid']);
    // Changer le mot de passe déconnecte toutes les sessions.
    return $membre !== null && $_SESSION['hash'] === $membre['hash'] ? $membre : null;
}

function adresseClient(): string
{
    if (derriereProxy() && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $adresses = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim(end($adresses));
    }
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

/** Au plus $maximum essais toutes les 15 minutes pour cette clé, comptés avant de vérifier. */
function peutEssayer(string $cle, int $maximum = 5): bool
{
    db()->prepare('DELETE FROM essais WHERE fin < ?')->execute([time()]);
    $requete = db()->prepare('INSERT INTO essais (cle, nombre, fin) VALUES (?, 1, ?)
        ON DUPLICATE KEY UPDATE nombre = nombre + 1 RETURNING nombre');
    $requete->execute([$cle, time() + 15 * 60]);
    $nombre = (int) $requete->fetchColumn();
    $requete->closeCursor();
    return $nombre <= $maximum;
}

function oublierEssais(string $cle): void
{
    db()->prepare('DELETE FROM essais WHERE cle = ?')->execute([$cle]);
}

/** Renvoie le membre connecté, null si les identifiants sont faux, false s'il y a eu trop d'essais. */
function connecter(string $pseudo, string $motDePasse): array|false|null
{
    $membre = membreParPseudo($pseudo);
    // Le compteur suit le compte, quelle que soit la façon d'écrire son pseudo.
    $cle = 'connexion:' . adresseClient() . ':' . ($membre['id'] ?? substr(md5(mb_strtolower(trim($pseudo))), 0, 12));
    // La seconde limite, par adresse, n'est jamais remise à zéro : se connecter à son propre compte
    // ne redonne pas des essais contre celui d'un autre.
    if (!peutEssayer('adresse:' . adresseClient(), 30) || !peutEssayer($cle)) {
        return false;
    }
    if (!password_verify($motDePasse, $membre['hash'] ?? '') || $membre === null) {
        return null;
    }
    oublierEssais($cle);
    identifier($membre);
    return $membre;
}

function deconnecter(): void
{
    ouvrirSession();
    $_SESSION = [];
    session_destroy();
    setcookie('dv', '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
}
