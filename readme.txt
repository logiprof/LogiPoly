=== LogiPoly – cartes numériques ===
Requires at least: 6.5
Requires PHP: 8.1
Stable tag: 1.15.1

Les cartes du jeu de plateau LogiPOLY sur smartphone, pour les apprentis logisticiens CFC.

== Description ==

Le plateau, les pions, les billets et les titres physiques restent sur la table. Les cartes et les dés passent sur le téléphone des joueurs (les vrais dés restent possibles).

* Cartes Question tirées au hasard dans LogiQ (anciennement LogiBanque), la banque commune des jeux de LogiProf (copie des questions Sensei et questions propres), selon les modules choisis pour la partie, toutes charges mélangées. Aucune question ne revient sur un plateau tant que la banque des modules n'est pas épuisée.
* Chrono de 60 s, ou 120 s pour les questions de Maths et de charge 3 (réglable). Le propriétaire peut répondre à la place du joueur, sur son propre téléphone.
* Cartes Chance modifiables dans l'administration (61 cartes au départ), import et export CSV. Chaque plateau a son paquet : une carte ne revient qu'une fois le paquet épuisé, au maximum 2 fois par partie.
* Effets automatiques : tours sautés, Black Friday, Flux tendu, quarantaine, cartes qui font tirer des questions.
* Codes à activer : les cartes à garder restent dans le téléphone du joueur, qui les active ou les cède.
* Zone quarantaine : question pour sortir, sortie payante après 2 échecs, 3 tours au maximum.
* Banquier : un joueur, qui joue aussi, vend les titres et gère les hypothèques depuis son téléphone.
* Titres de propriété : affichés chez le joueur avec prix, frais (doublés si le groupe est complet) et hypothèque ; les joueurs se cèdent leurs titres entre eux.
* 6 joueurs au maximum par plateau, sans compte : prénom et couleur du pion. L'appli indique à qui c'est le tour.
* Une fiche A4 par plateau avec QR code et code de 4 lettres. Résultats par partie et export CSV.

Nécessite l'extension LogiQ (banque de questions commune, anciennement LogiBanque), de préférence en version 1.2.0 ou plus récente. Sensei LMS n'est plus lu par LogiPoly : LogiQ garde sa propre copie des questions. LogiTour n'est pas nécessaire.

== Installation ==

1. Extensions › Ajouter › Téléverser l'extension : choisir logipoly.zip, puis Activer.
2. Réglages › Permaliens : cliquer une fois sur Enregistrer pour activer l'adresse /logipoly/.
3. LogiPoly › Titres de propriété : compléter les prix, frais et groupes.
4. LogiPoly › Nouvelle partie : choisir les modules, imprimer les fiches A4.

Les nouvelles versions publiées sur GitHub (logiprof/LogiPoly) s'installent automatiquement.

== Changelog ==

= 1.15.1 =
* Filtre logipoly_admin_page : e-logiPOLY affiche les pages Cartes Chance, Banque de questions, Titres de propriété et Réglages dans son propre menu, liens et retours compris.

= 1.15.0 =
Nouveautés reprises d'alpEDIA (0.9.1 à 0.11.7) :
* Question vue par tous : quand un joueur répond à une question à choix, les autres la voient sur leur téléphone et peuvent répondre pour s'entraîner (sans effet sur la partie), puis voient la correction et leur score d'entraînement. Ceux qui n'ont pas encore choisi : « À toi de t'entraîner » avant la correction.
* Correction : juste, seulement la bonne réponse ; faux, toutes les propositions en vert et en rouge.
* Calculatrice sur les questions avec des nombres.
* Chez un concurrent (dés de l'appli) : « Tu es chez … ! » et ce que le visiteur risque ; le propriétaire est prévenu dès que le pion arrive et a 10 s (au lieu de 7) pour répondre à sa place. Nouvelle règle : le propriétaire qui se trompe verse au visiteur la moitié des frais (au lieu de 100 $).
* Langue de chaque joueur : chacun choisit la langue de son appli (français, allemand, italien), même si la partie est dans une autre langue ; questions et correction dans sa langue, avec les mêmes lettres. Changement possible dans l'aide (?).
* Tout le journal du plateau, avec l'heure.
* Un service libre s'achète aussi avec une question (juste : moitié prix).
* Titres de propriété : lieu, logo choisi dans la Médiathèque, affichage Normal, Flouté ou Nom neutre ; « Flouter toutes les entreprises du plateau ». Le vrai nom d'une entreprise floutée n'est envoyé ni aux téléphones ni au beamer.

= 1.14.2 =
* Nouvelle partie : seuls les modules qui ont des questions à tirer sont proposés (comptés comme au tirage). Un module déjà choisi qui n'a plus de question reste visible pour pouvoir le décocher.

= 1.14.1 =
* L'appli n'est plus gardée en cache par les extensions de cache (FlyingPress, WP Rocket…) et se recharge d'elle-même si elle est plus ancienne que l'extension.

= 1.11.0 =
* Questions de calcul : l'énoncé complet (texte avec les données, tableau, image) s'affiche aussi pendant un Battle ; un titre comme « M101 - Mathématiques - Ex4 » passe en petit au-dessus. Battle sur une question de calcul : 90 s.
* Battle plus fiable : la question s'ouvre même si une fenêtre est ouverte, un bouton « Battle en cours » permet d'y revenir, et une réponse n'attend plus la fin d'une autre action.
* Annuler : le joueur annule sa dernière action pendant son tour (fin de tour, carte Chance, code, case choisie…) ; le banquier annule la dernière action du plateau, aussi un lancer de dés ou une réponse (le joueur ne peut pas : il relancerait ou répondrait en connaissant la réponse). Un Battle ne s'annule pas.
* Ordre fixe et même nombre de tours : « Fin de mon tour » envoyé deux fois ne saute plus personne, seul le joueur dont c'est le tour (ou le banquier) finit le tour, l'ordre ne change plus après le début, seul le banquier peut donner la main à un autre joueur. Compteur de tours par joueur. « Terminer la partie » (banquier, enseignant ou fin du temps) attend la fin du tour de table.
* Dés : choisis une seule fois au début de la partie, sur le téléphone du joueur qui commence (ou du banquier) ; ensuite verrouillés. Le réglage « Dés » disparaît de « Nouvelle partie ».
* Plus rapide quand toute la classe joue : les téléphones lisent un petit fichier de révision (uploads/logipoly-rev/) et ne demandent l'état complet que s'il a changé. Écran de chargement immédiat.
* Plus de zoom (pincer ou toucher deux fois).

= 1.10.0 =
* Dés dans l'appli (réglage « Dés » de chaque partie : « Dans l'appli » par défaut pour les nouvelles parties ; « Vrais dés » garde l'ancien fonctionnement, et les parties déjà créées restent avec les vrais dés). Le joueur dont c'est le tour touche « Lancer les dés » : les dés roulent à l'écran, l'appli dit sur quelle case poser son pion et ce qu'il y a à faire (acheter, Carte Question avec les frais calculés, carte Chance, taxe, Battle, quarantaine, Stockage temporaire, Livraison express). Passage par GO signalé (+200 $ par le banquier). Double 6 au premier lancer : on rejoue. L'appli sait en tout temps où est chaque pion ; « Ordre de jeu » permet de corriger une position (le banquier pour tous, chacun pour lui).
* Les autres téléphones voient le lancer et la case. Le banquier a un bouton « Vendre à … » quand le joueur tombe sur une entreprise libre.
* Cartes Chance qui déplacent (avancer, reculer, aller à GO ou sur une entreprise, quarantaine, Chariot fou, Fret retour, Livraison sur mesure) : l'appli déplace le pion et dit où le poser.
* Propriétaire : quand un joueur tire une Carte Question sur son entreprise, le propriétaire a 5 secondes pour toucher « Je réponds à sa place » sur son propre téléphone. Plus besoin d'échanger les téléphones ; le joueur de passage voit qui répond et le résultat.
* Battle sur les deux téléphones : compte à rebours « Prêts ? 3, 2, 1, OK ! », puis la même question à choix s'affiche chez les deux joueurs. Le premier qui touche la bonne réponse gagne ; une mauvaise réponse bloque celui qui l'a donnée. Personne en 30 s : chacun verse 100 $ à la banque. Sur une case Battle 100 $, l'adversaire est le joueur de droite.
* Traductions allemandes et italiennes des nouveaux écrans.

= 1.9.5 =
* Quitter le plateau : double validation (« Quitter le plateau ? » puis « Vraiment quitter ? », avec « Non, je reste »).
* Fenêtres : poignée en haut ; comme sur iPhone, tirer la fenêtre vers le bas la referme (un petit glissement la laisse ouverte). Les fenêtres s'ouvrent en haut (la fenêtre « Règles et aide » s'ouvrait parfois tout en bas).
* Écrans Carte Question, Carte Chance, Battle, Banque et Mes titres : la barre du haut avec le bouton retour reste visible quand on fait défiler.

= 1.9.4 =
* Chaque fenêtre de l'appli (règles et aide, Battle, banque, cartes…) a un bouton × en haut, toujours visible, pour la fermer sans descendre jusqu'en bas.

= 1.9.3 =
* Fin de tour automatique : après une réponse à une Carte Question (ou à une carte Chance à questions) et après l'achat d'une entreprise pendant son tour, un décompte de 10 secondes s'affiche sous « Fin de mon tour », puis l'appli passe toute seule au joueur suivant. Lien « Attendre » pour l'arrêter ; toucher une autre action l'arrête aussi.

= 1.9.2 =
* Bouton Battle sur l'accueil : le joueur choisit le montant de la case (100, 150 ou 250 $), son adversaire et le troisième joueur qui lit la question. Le téléphone du lecteur ouvre la question tout seul ; il indique qui a répondu le premier, vérifie la réponse, puis fait tenter l'autre joueur si c'était faux. L'appli annonce qui paie qui (ou 100 $ chacun à la banque) et l'écrit dans le journal. À deux joueurs, la question s'affiche sur le téléphone posé entre eux.
* Bonne réponse à une Carte Question pendant son tour : la partie le note dans le journal et passe toute seule au joueur suivant (« OK, au joueur suivant ») ; lien « J'ai fait un double 6 : je rejoue » pour reprendre la main.
* Sortie de quarantaine réussie : grand encadré « Lance les dés ! » puis bandeau sur l'accueil jusqu'à la suite du tour.
* Messages de verdict traduits en allemand et en italien ; aide de l'appli complétée (Battle, sortie de quarantaine).

= 1.9.1 =
* La banque de questions s'appelle LogiQ (anciennement LogiBanque) partout : page « Banque de questions », guide, avis, manuel de l'enseignant (PDF). Rien à réinstaller : l'identifiant « logibanque » ne change pas.
* Les questions sont lues dans la copie gardée par LogiQ 1.2.0 : LogiPoly ne lit plus Sensei, même pour vérifier qu'une question est publiée (c'est LogiQ qui retire les questions enlevées de Sensei, à la comparaison hebdomadaire). Le nombre de questions par module suit le même principe.
* Nouveau pour les jeux qui le demandent (e-logiPOLY en ligne, Battle) : tirage limité aux questions à propositions (QCM, vrai/faux), d'après le type gardé par LogiQ.
* Page « Banque de questions » : explique la copie de LogiQ et sa comparaison hebdomadaire avec Sensei.

= 1.9.0 =
* Langue de la partie : français, allemand ou italien, au choix de l'enseignant (Nouvelle partie et Modifier la partie). Appli des joueurs, messages, journal du plateau, cartes Chance (61 cartes traduites), groupes de titres, cartes Question et PDF de fin de partie dans cette langue. Le plateau et le livret imprimés restent en français.
* Questions dans la langue de la partie, lues dans LogiQ (anciennement LogiBanque) ; une question pas encore traduite s'affiche en français.
* Accueil de l'appli : choix Français · Deutsch · Italiano avant de saisir le code ; l'appli passe toute seule dans la langue de la partie.
* Cartes Chance : champs allemand et italien dans l'éditeur.

= 1.8.1 =
* Mes parties : les parties sans enseignant (parties en ligne d’e-logiPOLY) ne sont plus listées ; elles se gèrent dans e-logiPOLY.

= 1.8.0 =
* Points d’accroche pour e-logiPOLY (version virtuelle, extension séparée) : choix du plateau à la création d’une partie, badge et bouton « Vue beamer » dans Mes parties, redirection des QR codes des plateaux virtuels vers l’appli e-logiPOLY.

= 1.7.3 =
* Une question mise à la corbeille ou en brouillon dans Sensei n’est jamais tirée, quelle que soit la version de LogiBanque ; le nombre de questions par module ne la compte plus.

= 1.7.2 =
* Manuel de l’enseignant (PDF A4, 7 pages) : lien dans l’espace enseignant et dans le Guide de l’enseignant.
* Livret de règles : « fiche A4 » au lieu de « fiche A5 ».

= 1.7.1 =
* LogiBanque n'est plus déclarée « extension requise » (comme pour LogiTour) : la mise à jour ne bloque jamais LogiPoly. Tant que LogiBanque n'est pas active, un avis donne le lien pour la télécharger et les cartes Question l'indiquent.

= 1.7.0 =
* Les cartes Question viennent de LogiBanque, la banque commune à tous les jeux de LogiProf : LogiPoly n'a plus sa propre banque. L'extension LogiBanque est nécessaire.
* Les questions exclues, les doublons, les questions qui demandent un document de contexte et celles des modules désactivés dans LogiBanque ne sont plus tirées.
* Chaque tirage et chaque réponse juste ou fausse est compté dans les statistiques communes de LogiBanque.
* La page « Banque de questions » montre l'état de LogiBanque et renvoie vers elle ; les anciens outils (copie LogiTour, import Sensei, import/export CSV, exclusion) sont dans LogiBanque.
* Les anciennes tables lp_questions et lp_modules ne sont plus créées ; sur un site existant, elles restent jusqu'au nettoyage (LogiBanque les reprend à son installation).

= 1.6.2 =
* Durée de partie « Illimitée », choisie par défaut : la partie reste ouverte d’un cours à l’autre jusqu’à ce que le banquier ou l’enseignant la termine. Les durées de 2 heures à 6 jours restent proposées. Le réglage « Durée proposée » passe à Illimitée s’il était sur 6 jours.
* Mes parties : la date de fin (ou « Sans limite ») s’affiche sous « En cours ».
* Livret de règles mis à jour.

= 1.6.1 =
* Fiches des plateaux en A4 (une page par plateau) au lieu de A5 : logo, QR code et code plus grands ; liste des modules en colonnes, titres complets (codes seuls au-delà de 40 modules) ; le QR code se réduit tout seul si la liste est longue, pour que tout tienne sur la page.

= 1.6.0 =
* Espace enseignant sur une page du site, avec le code court [logipoly_enseignant], comme pour LogiTour : Mes parties, Nouvelle partie, Guide et livret de règles. Créer, modifier, supprimer et terminer une partie, imprimer les fiches A5, PDF des questions et bilan CSV, sans passer par l'administration.
* Accès : rôles choisis dans LogiPoly › Réglages (par défaut um_enseignant-logistique, comme LogiTour) et administrateurs. Chaque enseignant ne voit et ne gère que ses parties ; les administrateurs voient toutes les parties, avec le nom de l'enseignant.

= 1.5.2 =
* Fiches A5 : logo en couleur sur fond blanc, plus grand (il disparaissait à l'impression sans les arrière-plans) ; code du plateau et bande des groupes imprimés même sans l'option « Graphiques d'arrière-plan ».

= 1.5.1 =
* Mes parties : « Modifier » (nom, modules, propositions de réponse, durée jusqu'à 6 jours depuis la création, plateaux supplémentaires, rouvrir une partie terminée) et « Supprimer » avec double confirmation (plateaux, joueurs, résultats et PDF effacés). Les codes et les fiches A5 ne changent pas.
* Choix des modules : sélection rapide « Tronc commun » et « Orientation stockage », pour toutes les années ou par année ; étiquette « Stockage » sur les modules d'orientation ; « Tout décocher ».

= 1.5.0 =
* QCM à toucher : à la création de la partie, l'enseignant choisit d'afficher ou de masquer les propositions de réponse (QCM, vrai/faux). Affichées, l'élève touche sa réponse et l'appli dit tout de suite si c'est juste, avec la bonne réponse en vert et l'explication ; plusieurs bonnes réponses : sélection puis « Valider » ; chrono écoulé sans réponse = faux. Masquées : réponse orale puis « Voir la réponse », comme avant.
* Durée d'une partie au choix à la création (2 heures à 6 jours au maximum), pour jouer sur plusieurs cours ; ensuite la partie se termine seule et le PDF des questions est créé.
* « C'est à toi de jouer ! » : avis et vibration quand ton tour arrive ; titre de l'onglet « ● À toi ».
* Correctifs : texte des listes en bleu sur iPhone, haut d'écran sous la barre d'état en faisant défiler, paragraphes et images vides dans l'énoncé d'une question.
* Livret de règles mis à jour.

= 1.4.1 =
* Livret de règles imprimable (PDF A4) aux couleurs de la charte : lien dans « Règles et aide » de l'appli et dans le Guide de l'enseignant.

= 1.4.0 =
* Nouveau logo « plateau vu de dessus » et charte graphique : polices Archivo Expanded (titres) et Inter (texte) incluses dans l'extension, icône de l'appli, fiches A5 avec la bande des groupes.
* Fin de partie : le banquier termine la partie avec une double confirmation ; un PDF de toutes les questions vues sur le plateau, avec les réponses et les explications, est créé d'office. Chaque joueur peut le télécharger pendant 14 jours.
* Administration : PDF des questions par plateau ou pour toute la partie ; terminer une partie crée les PDF de tous les plateaux.
* Bibliothèque tFPDF (LGPL) pour créer les PDF.

= 1.3.0 =
* Banquier : case « Je suis le banquier » à l'inscription, modifiable dans « Ordre de jeu ». Son écran « Banque » sert à vendre les titres, hypothéquer, lever une hypothèque (valeur + frais de dossier, 50 $ par défaut) et reprendre un titre.
* Les joueurs n'ajoutent plus eux-mêmes leurs titres ; ils reçoivent un avis quand le banquier leur en vend un.

= 1.2.1 =
* Le logo LogiPOLY s'affiche seul, sans le carré ASFL SVBL (appli, administration, fiches A5).
* Nouvelle icône de l'appli sur l'écran d'accueil du téléphone.

= 1.2.0 =
* Banque de questions propre à LogiPoly : LogiTour n'est plus nécessaire. Copie unique du classement de LogiTour s'il est présent, ajout des nouvelles questions de Sensei (module lu dans la catégorie), import et export CSV, exclusion de questions.

= 1.1.0 =
* Les 22 titres de propriété et les 5 services complémentaires du plateau (prix, prestations, valeur hypothécaire, groupes de couleur).
* Logos des entreprises : import d'un zip dans Titres de propriété, affichage dans l'appli. Icônes des services incluses.
* Nouveau logo logiPOLY dans l'appli, l'administration et les fiches A5.
* Les services complémentaires ne sont plus hypothécables.

= 1.0.0 =
* Première version.
