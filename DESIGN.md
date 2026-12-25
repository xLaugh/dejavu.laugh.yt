# Déjà Vu : design

## Contexte
Listes des films, séries et animes regardés, une par membre. PC et téléphone.
Visiteur : lit le profil (photo ronde, pseudo, compteurs) puis la liste, si elle est publique. Membre connecté :
ajoute, note, supprime sur sa liste, et demande d’autres membres en ami.
Les commandes de modification sont masquées sur la liste d’un autre.
Référence demandée : ambiance Crunchyroll (sans reprendre son logo ni ses éléments de marque).

## Direction
Sombre, net, centré sur les affiches. Signature : la grille d'affiches 2:3 sur fond noir, accent orange réservé à l'action, aux étoiles et à la sélection.

## Tokens
Définis dans `frontend/src/style.css` (`@theme` Tailwind) : fond #000, surfaces #17181c / #23252b, accent #ff6a1a, rayon 4px, aucune ombre.
Titres en Barlow Condensed 700, texte en Barlow.

## Logo
« A, écho » : un V blanc entre deux copies orange décalées (opacité 35 % à gauche, 65 % à droite).
Composant `Logo.vue`, icône `public/favicon.svg`. Le mot « Déjà Vu » l’accompagne, « Vu » en orange.

## Accueil et mouvement
- Barre noire : logo à gauche, petite recherche au centre, boutons en pilule à droite (Amis, Ajouter, menu).
- Accueil (`/`) : visiteur, titre « Déjà vu ? » et affiches en éventail, puis derniers ajouts et listes publiques ;
  membre, derniers ajouts de ses amis puis les siens.
- Profil (`/u/pseudo`) : photo, pseudo, compteurs cliquables, la liste est en dessous.
- Signature « déjà vu » : l'image se dédouble puis se rassemble (titres, photo, survol des affiches).
- Animations sur `transform` et `opacity`, coupées si le système demande moins de mouvement.

## Règles
- Fiche : affiche, titre, étoiles sur 5 (demi-étoiles comprises), catégorie, version (VF, VOSTFR, VO) et saisons regardées. Une fiche par œuvre, pas par saison.
- Deux colonnes sous 560px, remplissage automatique au-delà.
- Focus visible, contrôles de 40px.
