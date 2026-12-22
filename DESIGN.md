# Déjà Vu : design

## Contexte
Liste publique des films, séries et animes regardés, partagée par son propriétaire. PC et téléphone.
Visiteur : lit le profil (photo ronde, pseudo, compteurs) puis la liste. Propriétaire connecté : ajoute, note, supprime, change la photo.
Les commandes de modification sont masquées aux visiteurs.
Référence demandée : ambiance Crunchyroll (sans reprendre son logo ni ses éléments de marque).

## Direction
Sombre, net, centré sur les affiches. Signature : la grille d'affiches 2:3 sur fond noir, accent orange réservé à l'action, aux étoiles et à la sélection.

## Tokens
Définis dans `frontend/src/style.css` (`@theme` Tailwind) : fond #000, surfaces #17181c / #23252b, accent #ff6a1a, rayon 4px, aucune ombre.
Titres en Barlow Condensed 700, texte en Barlow.

## Accueil et mouvement
- Barre noire : « Déjà Vu » à gauche, petite recherche au centre, boutons en pilule à droite.
- On arrive sur le profil (photo, pseudo, compteurs cliquables), la liste est en dessous.
- Signature « déjà vu » : l'image se dédouble puis se rassemble (titres, photo, survol des affiches).
- Animations sur `transform` et `opacity`, coupées si le système demande moins de mouvement.

## Règles
- Fiche : affiche, titre, étoiles sur 5 (demi-étoiles comprises), catégorie, version (VF, VOSTFR, VO) et saisons regardées. Une fiche par œuvre, pas par saison.
- Deux colonnes sous 560px, remplissage automatique au-delà.
- Focus visible, contrôles de 40px.
