<?php
declare(strict_types=1);

const DUREE_SESSION = 30 * 24 * 3600;
const PSEUDO_PAR_DEFAUT = 'laugh';

function derriereProxy(): bool
{
    return getenv('PROXY') === '1';
}

function compte(): ?array
{
    return db()->query('SELECT * FROM compte WHERE id = 1')->fetch() ?: null;
}

/** Crée le compte unique, ou change son pseudo et son mot de passe. La photo est conservée. */
function creerCompte(string $pseudo, string $motDePasse, bool $aChanger = false): void
{
    db()->prepare('INSERT INTO compte (id, pseudo, hash, a_changer) VALUES (1, :pseudo, :hash, :a_changer)
        ON DUPLICATE KEY UPDATE pseudo = VALUES(pseudo), hash = VALUES(hash), a_changer = VALUES(a_changer)')
        ->execute([
            'pseudo' => $pseudo,
            'hash' => password_hash($motDePasse, PASSWORD_DEFAULT),
            'a_changer' => (int) $aChanger,
        ]);
}

/** Au premier usage, crée le compte avec le mot de passe de départ du fichier .env. */
function creerCompteInitial(): void
{
    $motDePasse = (string) getenv('MOT_DE_PASSE_INITIAL');
    if ($motDePasse !== '' && !compte()) {
        creerCompte(PSEUDO_PAR_DEFAUT, $motDePasse, true);
    }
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

/** Change le mot de passe de la session ouverte et déconnecte les autres. */
function changerMotDePasse(string $nouveau): void
{
    creerCompte(compte()['pseudo'], $nouveau);
    session_regenerate_id(true);
    $_SESSION['hash'] = compte()['hash'];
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

function estConnecte(): bool
{
    // Pas de cookie, pas de session : un visiteur ne crée aucun fichier sur le serveur.
    if (!isset($_COOKIE['dv'])) {
        return false;
    }
    ouvrirSession();
    // Un cookie inventé ou périmé ne doit pas laisser de fichier de session derrière lui.
    if (!isset($_SESSION['hash'])) {
        session_destroy();
        return false;
    }
    // Changer le mot de passe déconnecte toutes les sessions.
    return $_SESSION['hash'] === (compte()['hash'] ?? null);
}

function adresseClient(): string
{
    if (derriereProxy() && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $adresses = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim(end($adresses));
    }
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

/** 5 essais de connexion par adresse toutes les 15 minutes, comptés avant de vérifier. */
function peutEssayer(string $ip): bool
{
    db()->prepare('DELETE FROM essais WHERE fin < ?')->execute([time()]);
    $requete = db()->prepare('INSERT INTO essais (ip, nombre, fin) VALUES (?, 1, ?)
        ON DUPLICATE KEY UPDATE nombre = nombre + 1 RETURNING nombre');
    $requete->execute([$ip, time() + 15 * 60]);
    $nombre = (int) $requete->fetchColumn();
    $requete->closeCursor();
    return $nombre <= 5;
}

/** Un mot de passe juste remet le compteur d'essais à zéro. */
function oublierEssais(): void
{
    db()->prepare('DELETE FROM essais WHERE ip = ?')->execute([adresseClient()]);
}

function connecter(string $pseudo, string $motDePasse): bool
{
    $compte = compte();
    $bonMotDePasse = password_verify($motDePasse, $compte['hash'] ?? '');
    if (!$compte || !$bonMotDePasse || mb_strtolower(trim($pseudo)) !== mb_strtolower($compte['pseudo'])) {
        return false;
    }
    oublierEssais();
    ouvrirSession();
    session_regenerate_id(true);
    $_SESSION['hash'] = $compte['hash'];
    return true;
}

function deconnecter(): void
{
    ouvrirSession();
    $_SESSION = [];
    session_destroy();
    setcookie('dv', '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
}
