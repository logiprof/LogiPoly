# LogiPoly – cartes numériques

Extension WordPress de LogiProf : les cartes du jeu de plateau **LogiPOLY** sur smartphone.
Le plateau, les pions, les dés, les billets et les titres physiques restent sur la table.

- **Cartes Question** tirées de la banque LogiTour selon les modules de la partie, sans répétition sur un plateau.
- **Cartes Chance** modifiables (61 cartes au départ), avec effets automatiques et codes à activer.
- **Quarantaine**, **titres de propriété** (frais doublés pour un groupe complet), ordre de jeu.
- 6 joueurs par plateau, sans compte. Une fiche A5 avec QR code par plateau.

Nécessite l'extension **LogiTour** (banque de questions) et **Sensei LMS**.

Appli des joueurs : `https://votre-site/logipoly/` · Administration : menu **LogiPoly**.

## Publier une version

Changer la version aux deux endroits de `logipoly.php` (`Version:` et `LP_VERSION`), puis pousser sur `main` :
l'action GitHub construit `logipoly.zip` et publie la release. Les sites l'installent automatiquement.
