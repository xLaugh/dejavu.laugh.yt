<?php
// Créer un compte ou changer un mot de passe :  docker compose exec deja-vu php bin/compte.php
// Le tout premier compte créé est l'administrateur.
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

// Entrée garde le pseudo proposé : celui de l'administrateur.
$premier = administrateur();
$propose = $premier['pseudo'] ?? PSEUDO_PAR_DEFAUT;
$pseudo = trim(demander("Pseudo [$propose] : ")) ?: $propose;
$membre = membreParPseudo($pseudo);
if ($membre === null && ($erreur = erreurPseudo($pseudo)) !== null) {
    arreter($erreur);
}
$motDePasse = demander('Mot de passe (10 caractères minimum, invisible à la saisie) : ', true);
$erreur = erreurMotDePasse($motDePasse);
if ($erreur !== null) {
    arreter($erreur);
}
if (demander('Confirme le mot de passe : ', true) !== $motDePasse) {
    arreter('Les deux mots de passe sont différents.');
}
if ($membre !== null) {
    definirMotDePasse($membre['id'], $motDePasse);
    fwrite(STDOUT, "Mot de passe de {$membre['pseudo']} changé.\n");
} else {
    creerMembre($pseudo, $motDePasse, $premier === null, $premier === null ? 'public' : 'amis');
    fwrite(STDOUT, "Compte $pseudo créé.\n");
}
