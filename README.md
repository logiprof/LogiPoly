# LogiPoly – cartes numériques

Extension WordPress de LogiProf : les cartes du jeu de plateau **LogiPOLY** sur smartphone.
Le plateau, les pions, les dés, les billets et les titres physiques restent sur la table.

- **Cartes Question** tirées de la banque de questions de LogiPoly (questions Sensei classées par module), sans répétition sur un plateau.
- **Cartes Chance** modifiables (61 cartes au départ), avec effets automatiques et codes à activer.
- **Banquier** (un joueur) : vente des titres, hypothèques.
- **Quarantaine**, **titres de propriété** (frais doublés pour un groupe complet), ordre de jeu.
- 6 joueurs par plateau, sans compte. Une fiche A5 avec QR code par plateau.

Nécessite **Sensei LMS**. Fonctionne sans LogiTour (son classement est copié une fois s'il est présent).

Appli des joueurs : `https://votre-site/logipoly/` · Administration : menu **LogiPoly**.

## Publier une version

Changer la version aux deux endroits de `logipoly.php` (`Version:` et `LP_VERSION`), puis pousser sur `main` :
l'action GitHub construit `logipoly.zip` et publie la release. Les sites l'installent automatiquement.
