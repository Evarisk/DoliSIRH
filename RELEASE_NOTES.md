# [DoliSIRH] [23.3.0] - Navette verrouillée à la dernière signature - Choix de la tâche au doigt sur téléphone

Description : Une navette signée par tous se verrouille d'elle-même et génère son document, et la page Navette montre où en est la navette de chaque salarié, avec un bouton pour la créer. Sur téléphone, la tâche à pointer se choisit en plein écran, projet puis tâche, avec la photo du projet.

**Cette version demande Saturne 23.13.0 ou supérieur.**

## Nouvelles fonctionnalités et innovations

### Navette verrouillée à la dernière signature

* La navette se verrouille d'elle-même dès que la dernière signature est posée, depuis la fiche comme depuis la page publique de signature, ou quand le dernier signataire attendu est déclaré absent.
* Elle ne se verrouille que si elle peut l'être : validée, signée par tous, écart d'heures à 00:00 et aucun temps sur un jour sans horaire. L'option « Autoriser la différence entre les heures travaillées et les heures consommées » lève la condition d'écart.
* Chaque verrouillage génère le document de la navette avec le modèle par défaut : bouton « Verrouiller » de la fiche, verrouillage en masse depuis la liste ou dernière signature.
* Si la génération du document échoue, la navette reste verrouillée et l'erreur est inscrite au journal.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.3.0/navette-verrouillee-document.png" alt="Fiche d'une navette verrouillée : boutons Modifier, Rouvrir, Signer et Verrouiller grisés, document PDF de la navette généré à 17:55, et dans les événements les deux signatures puis « Navette verrouillé(e) » à la même minute">

### Page Navette : signatures et transmission d'un coup d'œil

* Deux colonnes s'ajoutent pour chaque salarié du mois affiché :
  * « Signée » : une coche et la date quand tous ont signé, sinon le nombre de signatures manquantes. Au survol, chaque signataire avec son rôle et la date de sa signature.
  * « Transmise » : « Brouillon » avec un crayon tant que la navette n'est pas validée, un calendrier coché une fois validée, un cadenas une fois verrouillée ou archivée.
* Un salarié sans navette du mois a un bouton « Créer » dans la colonne « Transmise ». Il ouvre le formulaire déjà rempli : salarié, premier et dernier jour du mois, libellé à son nom.
* Une fois enregistrée, la nouvelle navette s'ouvre, prête à remplir puis à faire signer. « Annuler » revient sur la page Navette, au même mois.
* Le bouton n'apparaît qu'avec le droit de créer des navettes, et jamais pour un utilisateur externe. Avec l'option « Vérifier la date fin de navette », il reste grisé tant que la navette du mois ne peut pas être faite, avec au survol la date à partir de laquelle elle pourra l'être.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.3.0/navettes-signee-transmise.png" alt="Page Navette de novembre 2026 avec les colonnes Signée et Transmise : une navette en brouillon (crayon), un salarié sans navette avec le bouton Créer, une navette signée par tous et verrouillée le 09/12 ; l'infobulle de la colonne Signée liste le signataire et le responsable avec leur date de signature">

### Éléments variables de paie en carte

* Sur la fiche navette, les éléments variables de paie s'affichent en carte : un élément par ligne, avec sa quantité et ses actions.
* La quantité se règle avec les boutons − et + ou au clavier et s'enregistre au fil de l'eau, sans recharger la page. Entrée enregistre aussitôt, Échap rétablit la valeur.
* « Ajouter un élément » prend un produit ou service, ou une ligne libre, avec une précision facultative. Le crayon modifie la précision, la corbeille retire l'élément.
* Les éléments se modifient tant que la navette est en brouillon.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.3.0/navette-elements-paie.png" alt="Carte « Éléments variables de paie (6) » d'une navette en brouillon : Ticket restaurant 20, Abonnement trajet 1, Prime 13ème mois 0, Prime spéciale 0, Paniers repas 4, Forfait télétravail 2, chacun avec ses boutons − et +, un crayon et une corbeille, et le bouton « Ajouter un élément »">

### Application mobile : la tâche se choisit au doigt

* Sur l'onglet Pointer, les deux listes déroulantes Projet et Tâche laissent la place à un bouton Tâche, qui montre le libellé de la tâche, son projet et la photo du projet.
* Il ouvre un écran plein : recherche en haut, en caractères assez grands pour que l'iPhone ne zoome plus, accents ignorés ; les projets puis leurs tâches en grandes lignes ; une flèche pour revenir aux projets.
* Un projet qui n'a qu'une tâche la sélectionne d'office.
* En bas des tâches d'un projet, une ligne crée sa tâche par défaut « SPJ_<titre du projet> » quand elle manque (pas sur le projet RH).
* La photo d'un projet est la première image de ses documents, sinon l'icône de projet.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.3.0/pwa-tache.png" alt="Onglet Pointer sur téléphone : bouton Tâche « Pose des portes intérieures » avec le nom du projet et sa photo, puis les champs Début et Date et le bouton Pointer" width="32%"> <img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.3.0/pwa-choix-projet.png" alt="Écran plein « Choisir un projet » sur téléphone : recherche « tilleuls » et trois projets de chantier, chacun avec sa photo et sa référence" width="32%"> <img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.3.0/pwa-choix-tache.png" alt="Écran plein « Choisir une tâche » sur téléphone : flèche de retour, trois tâches du projet avec le temps passé et le temps prévu, la tâche choisie cochée, et en bas la ligne « Créer la tâche SPJ_… »" width="32%">

### Bouton « Installer l'application »

* Un bandeau « Installer l'application » en haut de l'écran de suivi du temps propose d'ajouter DoliSIRH à l'écran d'accueil du téléphone.
* Quand le navigateur ne sait pas l'installer d'un bouton (iPhone, Firefox), il montre les étapes à suivre. La croix le ferme.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.3.0/pwa-installer.png" alt="Écran Suivi temps sur téléphone : bandeau « Installer l'application — Ouvrez DoliSIRH directement depuis votre écran d'accueil » avec le bouton Installer et une croix, au-dessus des onglets Pointer, Semaine et Mensuel" width="32%">

### Administration : onglets regroupés

* La configuration du module range ses onglets en trois groupes : « Temps passé » (navette, projets et tâches, produits et services), « Certificat » et « Paramètres » (réglages, documents, application web progressive, à propos).

<img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.3.0/admin-onglets.png" alt="Configuration du module DoliSIRH : groupes d'onglets Temps passé, Certificat et Paramètres, ce dernier ouvert sur ses sous-onglets Réglages, Documents, Application Web Progressive et À propos">

## Améliorations & corrections

### Navette

* Supprimer un document de la navette demande maintenant confirmation, en disant ce que la suppression entraîne : retour en brouillon, signatures effacées, liens avec le temps consommé supprimés. La corbeille supprimait le document tout de suite, sans prévenir.
* Un utilisateur qui a le droit de modifier les navettes peut aussi modifier et supprimer leurs lignes. Il pouvait en ajouter, mais pas les modifier ni les supprimer.
* L'infobulle d'un salarié sans navette sur la page Navette affiche « Aucune navette », et non plus le texte brut « NoTimeSheet ».

### Documents

* Les navettes et les certificats en brouillon ou archivés, et les projets en brouillon, génèrent leur document : le bouton de génération était grisé.
* Fiche projet : les liens de téléchargement des documents portent de nouveau le bon paramètre d'entité (ils contenaient « 0entity=1 »).

### Temps consommé

* Après un ajout de temps ou une désaffectation, le tableau rechargé garde ses filtres et le jour, le mois et l'année affichés, au lieu de revenir sans filtre sur le mois en cours.
* La désaffectation vise bien l'utilisateur affiché.

### Horaires

* Les horaires enregistrés « BadFirstParameterForGETPOST » par d'anciennes versions (un jour laissé vide) sont remis à vide par la mise à jour. Ils restaient affichés dans les champs Horaires et réécrits à chaque enregistrement.

### Factures

* Liste des factures et des factures modèles : une facture portant plusieurs tags DoliSIRH n'apparaît plus qu'une fois, et ses montants ne sont plus comptés en double dans le total.
* La croix qui vide les filtres vide aussi le filtre par tag, et le tri et la pagination gardent tous les tags filtrés, plus seulement le dernier.
* Fiche facture : les tags DoliSIRH choisis à la création ne s'enregistrent plus aussi comme tags de facture du cœur, et ils se modifient après création avec le crayon de leur ligne.

### Tâches planifiées

* La tâche planifiée des certificats n'est plus ajoutée en double quand le module est activé dans une autre langue. La mise à jour renomme la tâche enregistrée et supprime ses copies.

## Testez les nouveautés maintenant

**Allez tester le verrouillage de la navette à la dernière signature sur la démo : [https://demodoli.digirisk.com/](https://demodoli.digirisk.com/)**

## Comparaison des versions [23.2.3](https://github.com/Evarisk/DoliSIRH/compare/23.2.3...23.3.0) et 23.3.0

* [#896] [Trigger] feat: navette verrouillée à la dernière signature quand elle peut l'être [`4be73598`](https://github.com/Evarisk/DoliSIRH/commit/4be73598)
* [#896] [TimeSheet] feat: document de la navette généré à chaque verrouillage [`2096d1fe`](https://github.com/Evarisk/DoliSIRH/commit/2096d1fe)
* [#895] [TimeSheet] fix: page Navette, la navette créée s'ouvre et la case « Transmise » suit son état [`6609724b`](https://github.com/Evarisk/DoliSIRH/commit/6609724b)
* [#893] [Hook] fix: plus d'erreur JS sur le formulaire de navette sans lien de création de tiers [`9151e88a`](https://github.com/Evarisk/DoliSIRH/commit/9151e88a)
* [#893] [TimeSheet] feat: bouton « Créer » sur la page Navette pour un salarié sans navette du mois [`aaba22c7`](https://github.com/Evarisk/DoliSIRH/commit/aaba22c7)
* [#891] [TimeSheet] fix: confirmation avant de supprimer un document de la navette [`8d9734c0`](https://github.com/Evarisk/DoliSIRH/commit/8d9734c0)
* [#888] [TimeSheet] feat: éléments variables de paie en carte, quantité en − / + enregistrée au fil de l'eau [`c852cf65`](https://github.com/Evarisk/DoliSIRH/commit/c852cf65)
* [#887] [Document] fix: generate the timesheet, certificate and project documents at every status [`904ecbe5`](https://github.com/Evarisk/DoliSIRH/commit/904ecbe5)
* [#885] [PWA] feat: choix de la tâche en écran plein sur téléphone, projet puis tâche, avec la photo du projet [`958b829c`](https://github.com/Evarisk/DoliSIRH/commit/958b829c)
* [#883] [IHM] feat: onglets de l'administration regroupés (Temps passé, Certificat, Paramètres) [`358822d7`](https://github.com/Evarisk/DoliSIRH/commit/358822d7)
* [#881] [PWA] add: bouton « Installer l'application » sur l'écran de suivi du temps [`87926e43`](https://github.com/Evarisk/DoliSIRH/commit/87926e43)
* [#407] [Invoice] fix: tags du filtre convertis en entiers (PHPStan) [`3877460b`](https://github.com/Evarisk/DoliSIRH/commit/3877460b)
* [#407] [Invoice] fix: tags DoliSIRH des factures sans doublon dans la liste, vidés par la croix, modifiables après création [`6d32a4f1`](https://github.com/Evarisk/DoliSIRH/commit/6d32a4f1)
* [#878] [TimeSheet] feat: colonnes Signée et Transmise sur la page Navette [`d8811fba`](https://github.com/Evarisk/DoliSIRH/commit/d8811fba)
* [#639] [WorkingHours] fix: nettoyage des horaires enregistrés en « BadFirstParameterForGETPOST » [`eb36704f`](https://github.com/Evarisk/DoliSIRH/commit/eb36704f)
* [#875] [Cron] fix: certificate job declared with its translation key [`49b89aef`](https://github.com/Evarisk/DoliSIRH/commit/49b89aef)
* [#253] [TimeSpent] fix: le tableau rechargé après un ajout de temps garde ses filtres [`9a276ddd`](https://github.com/Evarisk/DoliSIRH/commit/9a276ddd)
* [#544] [TimeSheet] fix: le droit de modifier les navettes vaut pour leurs lignes [`2fbe779e`](https://github.com/Evarisk/DoliSIRH/commit/2fbe779e)
