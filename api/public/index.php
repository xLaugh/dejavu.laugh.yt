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

$app = AppFactory::create();

function json(Response $reponse, array $donnees, int $statut = 200): Response
{
    $reponse->getBody()->write(json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    return $reponse->withStatus($statut)
        ->withHeader('Content-Type', 'application/json; charset=utf-8')
        ->withHeader('Cache-Control', 'no-store');
}

function corps(Request $requete): array
{
    $donnees = json_decode((string) $requete->getBody(), true, 8);
    return is_array($donnees) ? $donnees : [];
}

// Exiger du JSON empêche le formulaire d'un autre site d'envoyer des données.
$exigerJson = function (Request $requete, Handler $suite) use ($app): Response {
    if (!str_starts_with($requete->getHeaderLine('Content-Type'), 'application/json')) {
        return json($app->getResponseFactory()->createResponse(), ['error' => 'Demande invalide.'], 400);
    }
    return $suite->handle($requete);
};

$session = function (Request $requete, Handler $suite) use ($app): Response {
    if (!estConnecte()) {
        return json($app->getResponseFactory()->createResponse(), ['error' => 'Connecte-toi pour modifier la liste.'], 401);
    }
    return $suite->handle($requete);
};

// Connecté, et le mot de passe de départ a été remplacé.
$proprietaire = function (Request $requete, Handler $suite) use ($app): Response {
    $reponse = $app->getResponseFactory()->createResponse();
    if (!estConnecte()) {
        return json($reponse, ['error' => 'Connecte-toi pour modifier la liste.'], 401);
    }
    if (compte()['a_changer']) {
        return json($reponse, ['error' => 'Change d’abord ton mot de passe.'], 403);
    }
    return $suite->handle($requete);
};

$app->get('/api/page', function (Request $requete, Response $reponse) {
    creerCompteInitial();
    $compte = compte();
    $connecte = estConnecte();
    return json($reponse, [
        'pseudo' => $compte['pseudo'] ?? PSEUDO_PAR_DEFAUT,
        'photo' => $compte['photo'] ?? '',
        'connecte' => $connecte,
        'aChanger' => $connecte && $compte['a_changer'],
        'items' => toutesLesFiches(),
    ]);
});

$app->post('/api/connexion', function (Request $requete, Response $reponse) {
    $donnees = corps($requete);
    if (!peutEssayer(adresseClient())) {
        return json($reponse, ['error' => 'Trop d’essais. Réessaie dans 15 minutes.'], 429);
    }
    creerCompteInitial();
    if (!compte()) {
        return json($reponse, ['error' => 'Aucun compte : lance « php bin/compte.php » sur le serveur.'], 401);
    }
    $pseudo = is_string($donnees['pseudo'] ?? null) ? $donnees['pseudo'] : '';
    $motDePasse = is_string($donnees['motDePasse'] ?? null) ? $donnees['motDePasse'] : '';
    if (!connecter($pseudo, $motDePasse)) {
        return json($reponse, ['error' => 'Pseudo ou mot de passe incorrect.'], 401);
    }
    return json($reponse, []);
})->add($exigerJson);

$app->post('/api/deconnexion', function (Request $requete, Response $reponse) {
    deconnecter();
    return json($reponse, []);
})->add($session)->add($exigerJson);

$app->put('/api/mot-de-passe', function (Request $requete, Response $reponse) {
    $donnees = corps($requete);
    $actuel = is_string($donnees['actuel'] ?? null) ? $donnees['actuel'] : '';
    $nouveau = is_string($donnees['nouveau'] ?? null) ? $donnees['nouveau'] : '';
    // Même limite que la connexion : on ne devine pas le mot de passe par ce chemin.
    if (!peutEssayer(adresseClient())) {
        return json($reponse, ['error' => 'Trop d’essais. Réessaie dans 15 minutes.'], 429);
    }
    if (!password_verify($actuel, compte()['hash'])) {
        return json($reponse, ['error' => 'Mot de passe actuel incorrect.'], 400);
    }
    oublierEssais();
    $erreur = erreurMotDePasse($nouveau)
        ?? ($nouveau === $actuel ? 'Choisis un mot de passe différent de l’actuel.' : null);
    if ($erreur !== null) {
        return json($reponse, ['error' => $erreur], 400);
    }
    changerMotDePasse($nouveau);
    return json($reponse, []);
})->add($session)->add($exigerJson);

$app->put('/api/photo', function (Request $requete, Response $reponse) {
    $photo = imageValide(corps($requete)['photo'] ?? '');
    db()->prepare('UPDATE compte SET photo = ? WHERE id = 1')->execute([$photo]);
    return json($reponse, ['photo' => $photo]);
})->add($proprietaire)->add($exigerJson);

$app->put('/api/items/{id:[A-Za-z0-9_-]{1,64}}', function (Request $requete, Response $reponse, array $args) {
    $fiche = nettoyerFiche($args['id'], corps($requete));
    if ($fiche === null) {
        return json($reponse, ['error' => 'Titre ou catégorie manquant.'], 400);
    }
    enregistrerFiche($fiche);
    return json($reponse, $fiche);
})->add($proprietaire)->add($exigerJson);

$app->delete('/api/items/{id:[A-Za-z0-9_-]{1,64}}', function (Request $requete, Response $reponse, array $args) {
    db()->prepare('DELETE FROM items WHERE id = ?')->execute([$args['id']]);
    return json($reponse, []);
})->add($proprietaire);

$app->addRoutingMiddleware();

// Les détails d'une erreur vont dans les journaux, jamais au visiteur.
$erreurs = $app->addErrorMiddleware(false, true, true);
$erreurs->setDefaultErrorHandler(function (Request $requete, Throwable $erreur) use ($app): Response {
    $statut = $erreur instanceof HttpException ? $erreur->getCode() : 500;
    if ($statut === 500) {
        error_log((string) $erreur);
    }
    return json($app->getResponseFactory()->createResponse(), ['error' => 'Demande impossible.'], $statut);
});

$app->run();
