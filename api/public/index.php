<?php
declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\Exception\HttpException;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/auth.php';
require __DIR__ . '/../src/social.php';

$app = AppFactory::create();

function json(Response $reponse, array $donnees, int $statut = 200): Response
{
    $reponse->getBody()->write(json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    return $reponse->withStatus($statut)
        ->withHeader('Content-Type', 'application/json; charset=utf-8')
        ->withHeader('Cache-Control', 'no-store');
}

function refus(Response $reponse, string $message, int $statut = 400): Response
{
    return json($reponse, ['error' => $message], $statut);
}

function corps(Request $requete): array
{
    $donnees = json_decode((string) $requete->getBody(), true, 8);
    return is_array($donnees) ? $donnees : [];
}

function texte(array $donnees, string $cle): string
{
    return is_string($donnees[$cle] ?? null) ? $donnees[$cle] : '';
}

// Exiger du JSON empêche le formulaire d'un autre site d'envoyer des données.
$exigerJson = function (Request $requete, Handler $suite) use ($app): Response {
    if (!str_starts_with($requete->getHeaderLine('Content-Type'), 'application/json')) {
        return refus($app->getResponseFactory()->createResponse(), 'Demande invalide.');
    }
    return $suite->handle($requete);
};

/** Réserve une route aux membres connectés. Le membre est dans l'attribut « moi » de la demande. */
$exiger = fn (bool $motDePasseDefinitif, bool $admin = false) =>
    function (Request $requete, Handler $suite) use ($app, $motDePasseDefinitif, $admin): Response {
        $reponse = $app->getResponseFactory()->createResponse();
        $moi = moi();
        if ($moi === null) {
            return refus($reponse, 'Connecte-toi d’abord.', 401);
        }
        if ($motDePasseDefinitif && $moi['a_changer']) {
            return refus($reponse, 'Change d’abord ton mot de passe.', 403);
        }
        if ($admin && !$moi['admin']) {
            return refus($reponse, 'Réservé à l’administrateur.', 403);
        }
        return $suite->handle($requete->withAttribute('moi', $moi));
    };
$session = $exiger(false);
$membre = $exiger(true);
$admin = $exiger(true, true);

// ---- Lecture d'un profil ----

/** Ce que l'interface sait du membre connecté. */
function resume(?array $moi): ?array
{
    return $moi === null ? null : [
        'pseudo' => $moi['pseudo'],
        'visibility' => $moi['visibility'],
        'aChanger' => (bool) $moi['a_changer'],
        'admin' => (bool) $moi['admin'],
        'demandes' => demandesRecues($moi['id']),
    ];
}

$app->get('/api/moi', function (Request $requete, Response $reponse) {
    return json($reponse, ['moi' => resume(moi())]);
});

$app->get('/api/page', function (Request $requete, Response $reponse) {
    creerCompteInitial();
    $moi = moi();
    $pseudo = texte($requete->getQueryParams(), 'u');
    // Sans pseudo : sa propre liste, ou celle de l'administrateur pour un visiteur.
    $profil = $pseudo !== '' ? membreParPseudo($pseudo) : ($moi ?? administrateur());
    $visible = $profil !== null && peutVoir($moi, $profil);
    $chezMoi = $moi !== null && $profil !== null && $moi['id'] === $profil['id'];
    return json($reponse, [
        'moi' => resume($moi),
        'profil' => $profil === null ? null : [
            'pseudo' => $profil['pseudo'],
            // La photo d'un profil fermé n'est montrée qu'aux membres.
            'photo' => $visible || $moi !== null ? $profil['photo'] : '',
            'visibility' => $chezMoi ? $profil['visibility'] : null,
            'visible' => $visible,
            'relation' => relation($moi, $profil),
        ],
        'items' => $visible ? fichesDe($profil['id']) : [],
    ]);
});

// ---- Accueil ----

$app->get('/api/accueil', function (Request $requete, Response $reponse) {
    creerCompteInitial();
    $moi = moi();
    // 0 : aucun membre, pour un visiteur.
    $id = $moi['id'] ?? 0;
    $nombreAmis = $moi === null ? 0 : count(mesAmis($id)['amis']);
    return json($reponse, [
        'moi' => resume($moi),
        'amis' => $nombreAmis,
        'chezLesAmis' => $moi === null ? [] : derniersAjouts($id, true, 12),
        'miens' => $moi === null ? [] : array_slice(fichesDe($id), 0, 6),
        // Un visiteur découvre le site par les listes publiques.
        'recents' => $moi === null ? derniersAjouts($id, false, 12) : [],
        'listes' => listesPubliques($id),
    ]);
});

// ---- Comptes ----

$app->post('/api/connexion', function (Request $requete, Response $reponse) {
    $donnees = corps($requete);
    creerCompteInitial();
    if (!administrateur()) {
        return refus($reponse, 'Aucun compte : lance « php bin/compte.php » sur le serveur.', 401);
    }
    $resultat = connecter(texte($donnees, 'pseudo'), texte($donnees, 'motDePasse'));
    if ($resultat === false) {
        return refus($reponse, 'Trop d’essais. Réessaie dans 15 minutes.', 429);
    }
    if ($resultat === null) {
        return refus($reponse, 'Pseudo ou mot de passe incorrect.', 401);
    }
    return json($reponse, ['pseudo' => $resultat['pseudo']]);
})->add($exigerJson);

$app->post('/api/inscription', function (Request $requete, Response $reponse) {
    $donnees = corps($requete);
    $pseudo = trim(texte($donnees, 'pseudo'));
    $motDePasse = texte($donnees, 'motDePasse');
    $erreur = erreurPseudo($pseudo) ?? erreurMotDePasse($motDePasse);
    if ($erreur !== null) {
        return refus($reponse, $erreur);
    }
    // Freine la recherche d'un code au hasard.
    if (!peutEssayer('inscription:' . adresseClient(), 10)) {
        return refus($reponse, 'Trop d’essais. Réessaie dans 15 minutes.', 429);
    }
    $resultat = inscrire(texte($donnees, 'code'), $pseudo, $motDePasse);
    if (is_string($resultat)) {
        return refus($reponse, $resultat);
    }
    identifier($resultat);
    return json($reponse, ['pseudo' => $resultat['pseudo']]);
})->add($exigerJson);

$app->post('/api/deconnexion', function (Request $requete, Response $reponse) {
    deconnecter();
    return json($reponse, []);
})->add($session)->add($exigerJson);

/** Vérifie le mot de passe d'un membre connecté, avec la même limite qu'à la connexion. */
function verifierMotDePasse(array $moi, string $motDePasse, Response $reponse): ?Response
{
    $cle = 'mdp:' . $moi['id'];
    if (!peutEssayer($cle)) {
        return refus($reponse, 'Trop d’essais. Réessaie dans 15 minutes.', 429);
    }
    if (!password_verify($motDePasse, $moi['hash'])) {
        return refus($reponse, 'Mot de passe actuel incorrect.');
    }
    oublierEssais($cle);
    return null;
}

$app->put('/api/mot-de-passe', function (Request $requete, Response $reponse) {
    $donnees = corps($requete);
    $moi = $requete->getAttribute('moi');
    $actuel = texte($donnees, 'actuel');
    $nouveau = texte($donnees, 'nouveau');
    if ($echec = verifierMotDePasse($moi, $actuel, $reponse)) {
        return $echec;
    }
    $erreur = erreurMotDePasse($nouveau)
        ?? ($nouveau === $actuel ? 'Choisis un mot de passe différent de l’actuel.' : null);
    if ($erreur !== null) {
        return refus($reponse, $erreur);
    }
    definirMotDePasse($moi['id'], $nouveau);
    // Cette session reste ouverte, les autres sont fermées.
    identifier(membreParId($moi['id']));
    return json($reponse, []);
})->add($session)->add($exigerJson);

$app->delete('/api/compte', function (Request $requete, Response $reponse) {
    $moi = $requete->getAttribute('moi');
    if ($moi['admin']) {
        return refus($reponse, 'Le compte administrateur ne peut pas être supprimé ici.', 403);
    }
    if ($echec = verifierMotDePasse($moi, texte(corps($requete), 'motDePasse'), $reponse)) {
        return $echec;
    }
    // Les fiches et les liens partent avec le compte.
    db()->prepare('DELETE FROM users WHERE id = ?')->execute([$moi['id']]);
    deconnecter();
    return json($reponse, []);
})->add($session)->add($exigerJson);

$app->put('/api/photo', function (Request $requete, Response $reponse) {
    $photo = imageValide(corps($requete)['photo'] ?? '');
    // Toujours un fichier envoyé, jamais un lien vers un autre site.
    if (str_starts_with($photo, 'https://') || strlen($photo) > 200_000) {
        return refus($reponse, 'Image refusée.');
    }
    db()->prepare('UPDATE users SET photo = ? WHERE id = ?')->execute([$photo, $requete->getAttribute('moi')['id']]);
    return json($reponse, ['photo' => $photo]);
})->add($membre)->add($exigerJson);

$app->put('/api/profil', function (Request $requete, Response $reponse) {
    $visibilite = texte(corps($requete), 'visibility');
    if (!in_array($visibilite, ['public', 'amis', 'prive'], true)) {
        return refus($reponse, 'Demande invalide.');
    }
    db()->prepare('UPDATE users SET visibility = ? WHERE id = ?')
        ->execute([$visibilite, $requete->getAttribute('moi')['id']]);
    return json($reponse, []);
})->add($membre)->add($exigerJson);

// ---- Sa liste ----

$app->put('/api/items/{id:[A-Za-z0-9_-]{1,64}}', function (Request $requete, Response $reponse, array $args) {
    $moi = $requete->getAttribute('moi');
    $fiche = nettoyerFiche($args['id'], corps($requete));
    if ($fiche === null) {
        return refus($reponse, 'Titre ou catégorie manquant.');
    }
    if (!$moi['admin'] && ($erreur = refusFiche($moi['id'], $fiche)) !== null) {
        return refus($reponse, $erreur);
    }
    enregistrerFiche($moi['id'], $fiche);
    return json($reponse, $fiche);
})->add($membre)->add($exigerJson);

$app->delete('/api/items/{id:[A-Za-z0-9_-]{1,64}}', function (Request $requete, Response $reponse, array $args) {
    db()->prepare('DELETE FROM items WHERE user_id = ? AND id = ?')
        ->execute([$requete->getAttribute('moi')['id'], $args['id']]);
    return json($reponse, []);
})->add($membre);

// ---- Amis ----

$app->get('/api/membres', function (Request $requete, Response $reponse) {
    $q = texte($requete->getQueryParams(), 'q');
    return json($reponse, ['membres' => chercherMembres($requete->getAttribute('moi'), $q)]);
})->add($membre);

$app->get('/api/amis', function (Request $requete, Response $reponse) {
    return json($reponse, mesAmis($requete->getAttribute('moi')['id']));
})->add($membre);

$app->post('/api/amis', function (Request $requete, Response $reponse) {
    $moi = $requete->getAttribute('moi');
    $donnees = corps($requete);
    $autre = membreParPseudo(texte($donnees, 'pseudo'));
    if ($autre === null) {
        return refus($reponse, 'Membre introuvable.', 404);
    }
    $erreur = agir($moi, $autre, texte($donnees, 'action'));
    if ($erreur !== null) {
        return refus($reponse, $erreur);
    }
    return json($reponse, ['relation' => relation($moi, $autre)]);
})->add($membre)->add($exigerJson);

// ---- Administration ----

/** Le membre visé par une action d'administration, jamais un administrateur. */
function membreGere(string $pseudo): ?array
{
    $membre = membreParPseudo($pseudo);
    return $membre !== null && !$membre['admin'] ? $membre : null;
}

$app->get('/api/admin', function (Request $requete, Response $reponse) {
    $membres = db()->query('SELECT u.pseudo, u.photo, u.visibility, u.admin, u.created, COUNT(i.id) AS fiches
        FROM users u LEFT JOIN items i ON i.user_id = u.id GROUP BY u.id ORDER BY u.id')->fetchAll();
    $invitations = db()->prepare('SELECT code, expire FROM invitations WHERE expire > ? ORDER BY expire DESC');
    $invitations->execute([time()]);
    return json($reponse, [
        'membres' => array_map(fn (array $m) => [...$m, 'admin' => (bool) $m['admin']], $membres),
        'invitations' => $invitations->fetchAll(),
    ]);
})->add($admin);

$app->post('/api/admin/invitations', function (Request $requete, Response $reponse) {
    return json($reponse, ['code' => creerInvitation()]);
})->add($admin)->add($exigerJson);

$app->delete('/api/admin/invitations/{code:[A-Z0-9]{12}}', function (Request $requete, Response $reponse, array $args) {
    db()->prepare('DELETE FROM invitations WHERE code = ?')->execute([$args['code']]);
    return json($reponse, []);
})->add($admin);

// Mot de passe oublié : un mot de passe provisoire, à remplacer à la connexion suivante.
$app->post('/api/admin/mot-de-passe', function (Request $requete, Response $reponse) {
    $vise = membreGere(texte(corps($requete), 'pseudo'));
    if ($vise === null) {
        return refus($reponse, 'Membre introuvable.', 404);
    }
    $provisoire = bin2hex(random_bytes(8));
    definirMotDePasse($vise['id'], $provisoire, true);
    return json($reponse, ['motDePasse' => $provisoire]);
})->add($admin)->add($exigerJson);

// Modération : retirer une photo, ou supprimer un compte avec tout son contenu.
$app->post('/api/admin/moderation', function (Request $requete, Response $reponse) {
    $donnees = corps($requete);
    $vise = membreGere(texte($donnees, 'pseudo'));
    if ($vise === null) {
        return refus($reponse, 'Membre introuvable.', 404);
    }
    $sql = match (texte($donnees, 'action')) {
        'photo' => "UPDATE users SET photo = '' WHERE id = ?",
        'supprimer' => 'DELETE FROM users WHERE id = ?',
        default => null,
    };
    if ($sql === null) {
        return refus($reponse, 'Action inconnue.');
    }
    db()->prepare($sql)->execute([$vise['id']]);
    return json($reponse, []);
})->add($admin)->add($exigerJson);

$app->addRoutingMiddleware();

// Les détails d'une erreur vont dans les journaux, jamais au visiteur.
$erreurs = $app->addErrorMiddleware(false, true, true);
$erreurs->setDefaultErrorHandler(function (Request $requete, Throwable $erreur) use ($app): Response {
    $statut = $erreur instanceof HttpException ? $erreur->getCode() : 500;
    if ($statut === 500) {
        error_log((string) $erreur);
    }
    return refus($app->getResponseFactory()->createResponse(), 'Demande impossible.', $statut);
});

$app->run();
