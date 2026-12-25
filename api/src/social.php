<?php
// Visibilité des listes, amis, invitations.
declare(strict_types=1);

const DEMANDES_MAX = 50;
const DUREE_INVITATION = 14 * 24 * 3600;

/** État du lien posé par $de vers $vers : 'demande', 'ami', 'bloque' ou null. */
function lien(int $de, int $vers): ?string
{
    $requete = db()->prepare('SELECT etat FROM liens WHERE de = ? AND vers = ?');
    $requete->execute([$de, $vers]);
    return $requete->fetchColumn() ?: null;
}

/** Ce qu'est $autre pour $moi. Être bloqué par l'autre n'est pas révélé. */
function relation(?array $moi, array $autre): string
{
    if ($moi === null) {
        return 'aucune';
    }
    if ($moi['id'] === $autre['id']) {
        return 'moi';
    }
    $aller = lien($moi['id'], $autre['id']);
    $retour = lien($autre['id'], $moi['id']);
    return match (true) {
        $aller === 'bloque' => 'bloque',
        $aller === 'ami' || $retour === 'ami' => 'ami',
        $retour === 'demande' => 'recue',
        $aller === 'demande' => 'envoyee',
        default => 'aucune',
    };
}

/** La règle unique qui décide qui voit une liste. */
function peutVoir(?array $moi, array $profil): bool
{
    if ($moi !== null) {
        if ($moi['id'] === $profil['id']) {
            return true;
        }
        if (lien($moi['id'], $profil['id']) === 'bloque' || lien($profil['id'], $moi['id']) === 'bloque') {
            return false;
        }
    }
    return match ($profil['visibility']) {
        'public' => true,
        'amis' => relation($moi, $profil) === 'ami',
        default => false,
    };
}

/** Demander, accepter, retirer, bloquer, débloquer. Renvoie un message d'erreur, ou null. */
function agir(array $moi, array $autre, string $action): ?string
{
    $a = $moi['id'];
    $b = $autre['id'];
    if ($a === $b) {
        return 'C’est toi.';
    }
    $paire = '((de = ? AND vers = ?) OR (de = ? AND vers = ?))';
    switch ($action) {
        case 'demander':
            if (lien($a, $b) === 'bloque') {
                return 'Débloque d’abord ce membre.';
            }
            if (lien($b, $a) === 'bloque') {
                return 'Demande impossible.';
            }
            if (relation($moi, $autre) === 'ami') {
                return null;
            }
            // L'autre avait déjà demandé : c'est un accord.
            if (lien($b, $a) === 'demande') {
                return agir($moi, $autre, 'accepter');
            }
            $requete = db()->prepare("SELECT COUNT(*) FROM liens WHERE de = ? AND etat = 'demande'");
            $requete->execute([$a]);
            if ($requete->fetchColumn() >= DEMANDES_MAX) {
                return 'Trop de demandes en attente.';
            }
            db()->prepare("INSERT IGNORE INTO liens (de, vers, etat) VALUES (?, ?, 'demande')")->execute([$a, $b]);
            return null;
        case 'accepter':
            $requete = db()->prepare("UPDATE liens SET etat = 'ami' WHERE de = ? AND vers = ? AND etat = 'demande'");
            $requete->execute([$b, $a]);
            if ($requete->rowCount() === 0) {
                return 'Cette demande n’existe plus.';
            }
            db()->prepare("DELETE FROM liens WHERE de = ? AND vers = ? AND etat = 'demande'")->execute([$a, $b]);
            return null;
        case 'retirer':
            // Annule, refuse ou retire un ami. Les blocages restent.
            db()->prepare("DELETE FROM liens WHERE $paire AND etat <> 'bloque'")->execute([$a, $b, $b, $a]);
            return null;
        case 'bloquer':
            db()->prepare("DELETE FROM liens WHERE $paire AND etat <> 'bloque'")->execute([$a, $b, $b, $a]);
            db()->prepare("REPLACE INTO liens (de, vers, etat) VALUES (?, ?, 'bloque')")->execute([$a, $b]);
            return null;
        case 'debloquer':
            db()->prepare("DELETE FROM liens WHERE de = ? AND vers = ? AND etat = 'bloque'")->execute([$a, $b]);
            return null;
        default:
            return 'Action inconnue.';
    }
}

/** Amis, demandes reçues et envoyées, membres bloqués. */
function mesAmis(int $moi): array
{
    $requete = db()->prepare("SELECT u.pseudo, u.photo, l.etat, l.de = ? AS de_moi
        FROM liens l JOIN users u ON u.id = IF(l.de = ?, l.vers, l.de)
        WHERE l.de = ? OR (l.vers = ? AND l.etat <> 'bloque')
        ORDER BY u.pseudo");
    $requete->execute([$moi, $moi, $moi, $moi]);
    $listes = ['amis' => [], 'recues' => [], 'envoyees' => [], 'bloques' => []];
    foreach ($requete as $ligne) {
        $liste = match (true) {
            $ligne['etat'] === 'ami' => 'amis',
            $ligne['etat'] === 'bloque' => 'bloques',
            (bool) $ligne['de_moi'] => 'envoyees',
            default => 'recues',
        };
        $listes[$liste][] = ['pseudo' => $ligne['pseudo'], 'photo' => $ligne['photo']];
    }
    return $listes;
}

function demandesRecues(int $moi): int
{
    $requete = db()->prepare("SELECT COUNT(*) FROM liens WHERE vers = ? AND etat = 'demande'");
    $requete->execute([$moi]);
    return (int) $requete->fetchColumn();
}

/** Recherche par pseudo. Les membres bloqués, dans un sens ou l'autre, n'apparaissent pas. */
function chercherMembres(array $moi, string $texte): array
{
    $texte = trim($texte);
    if (mb_strlen($texte) < 2) {
        return [];
    }
    $requete = db()->prepare("SELECT * FROM users u WHERE u.id <> ? AND u.pseudo LIKE ?
        AND NOT EXISTS (SELECT 1 FROM liens l WHERE l.etat = 'bloque'
            AND ((l.de = ? AND l.vers = u.id) OR (l.de = u.id AND l.vers = ?)))
        ORDER BY u.pseudo LIMIT 10");
    $requete->execute([$moi['id'], '%' . addcslashes(mb_substr($texte, 0, 40), '%_\\') . '%', $moi['id'], $moi['id']]);
    return array_map(
        fn (array $m) => ['pseudo' => $m['pseudo'], 'photo' => $m['photo'], 'relation' => relation($moi, $m)],
        $requete->fetchAll(),
    );
}

function creerInvitation(): string
{
    // Sans les caractères qui se confondent (0/O, 1/I/L).
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 12; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    db()->prepare('INSERT INTO invitations (code, expire) VALUES (?, ?)')->execute([$code, time() + DUREE_INVITATION]);
    return $code;
}

/** Crée le membre et consomme le code. Renvoie le membre, ou un message d'erreur. */
function inscrire(string $code, string $pseudo, string $motDePasse): array|string
{
    db()->beginTransaction();
    try {
        // Supprimer d'abord : un code ne peut pas servir deux fois, même en même temps.
        $requete = db()->prepare('DELETE FROM invitations WHERE code = ? AND expire > ?');
        $requete->execute([strtoupper(trim($code)), time()]);
        if ($requete->rowCount() !== 1) {
            db()->rollBack();
            return 'Code d’invitation invalide ou expiré.';
        }
        $id = creerMembre($pseudo, $motDePasse);
        db()->commit();
        return membreParId($id);
    } catch (PDOException $erreur) {
        db()->rollBack();
        if ($erreur->getCode() === '23000') {
            return 'Ce pseudo est déjà pris.';
        }
        throw $erreur;
    }
}

// ---- Page d'accueil ----

/** Vrai si aucun blocage, dans un sens ou l'autre, entre le membre « u » et celui passé deux fois. */
const SANS_BLOCAGE = "NOT EXISTS (SELECT 1 FROM liens b WHERE b.etat = 'bloque'
    AND ((b.de = ? AND b.vers = u.id) OR (b.de = u.id AND b.vers = ?)))";

/** Derniers ajouts des listes publiques, ou de celles des amis de $moi. */
function derniersAjouts(int $moi, bool $amis, int $combien): array
{
    $qui = $amis
        ? "u.visibility <> 'prive' AND EXISTS (SELECT 1 FROM liens l WHERE l.etat = 'ami'
            AND ((l.de = ? AND l.vers = u.id) OR (l.de = u.id AND l.vers = ?)))"
        : "u.visibility = 'public'";
    $requete = db()->prepare('SELECT i.id, i.title, i.type, i.stars, i.versions, i.seasons, i.image, i.added, u.pseudo
        FROM items i JOIN users u ON u.id = i.user_id
        WHERE ' . $qui . ' AND ' . SANS_BLOCAGE . ' ORDER BY i.added DESC LIMIT ' . $combien);
    $requete->execute($amis ? [$moi, $moi, $moi, $moi] : [$moi, $moi]);
    return array_map(lireFiche(...), $requete->fetchAll());
}

/** Les listes publiques qui ont au moins un titre, sauf la sienne. */
function listesPubliques(int $moi): array
{
    $requete = db()->prepare("SELECT u.pseudo, u.photo, COUNT(*) AS fiches, MAX(i.added) AS dernier
        FROM users u JOIN items i ON i.user_id = u.id
        WHERE u.visibility = 'public' AND u.id <> ? AND " . SANS_BLOCAGE . '
        GROUP BY u.id ORDER BY dernier DESC LIMIT 12');
    $requete->execute([$moi, $moi, $moi]);
    return array_map(
        fn (array $m) => ['pseudo' => $m['pseudo'], 'photo' => $m['photo'], 'fiches' => $m['fiches']],
        $requete->fetchAll(),
    );
}
