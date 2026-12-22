<?php
// Choisir ou changer son pseudo et son mot de passe :  docker compose exec deja-vu php bin/compte.php
declare(strict_types=1);

require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/auth.php';

function demander(string $question, bool $secret = false): string
{
    fwrite(STDOUT, $question);
    $masquer = $secret && stream_isatty(STDIN);
    if ($masquer) {
        shell_exec('stty -echo');
    }
    $reponse = fgets(STDIN);
    if ($masquer) {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    return rtrim((string) $reponse, "\r\n");
}

function arreter(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

// Entrée garde le pseudo proposé.
$propose = compte()['pseudo'] ?? PSEUDO_PAR_DEFAUT;
$pseudo = mb_substr(trim(demander("Pseudo [$propose] : ")), 0, 40) ?: $propose;
$motDePasse = demander('Mot de passe (10 caractères minimum, invisible à la saisie) : ', true);
$erreur = erreurMotDePasse($motDePasse);
if ($erreur !== null) {
    arreter($erreur);
}
if (demander('Confirme le mot de passe : ', true) !== $motDePasse) {
    arreter('Les deux mots de passe sont différents.');
}
creerCompte($pseudo, $motDePasse);
fwrite(STDOUT, "Compte enregistré.\n");
