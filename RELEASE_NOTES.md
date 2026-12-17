# [DoliSIRH] [23.4.0] - Pointer sur un projet, sans choisir de tâche

Description : dans l'application mobile, on pointe directement sur un projet : DoliSIRH range le temps tout seul. Les horaires de travail comptés sont toujours ceux de la bonne personne.

## Nouvelles fonctionnalités et innovations

### Pointer sur un projet

* Dans l'onglet Pointer de l'application, on ne choisit plus que le projet : un appui dans la liste suffit, plus besoin de connaître le découpage en tâches.
* Tout le temps pointé va sur la tâche par défaut du projet (SPJ_ suivi du titre du projet), reprise si elle existe, créée sinon. L'application affiche le projet partout : pointage en cours, arrêt, pointages du jour.
* Les « Tâches récentes » deviennent les « Projets récents ». La présence et les absences du projet RH se pointent toujours comme avant.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/DoliSIRH/refs/heads/assets/release-23.4.0/pointage-projet.png" alt="Application mobile, Choisir un projet : recherche et liste des projets, un appui pour pointer" width="390">

## Améliorations & corrections

### Horaires de travail

* Les écrans pouvaient compter les horaires de travail d'un autre utilisateur, dont l'identifiant ressemblait (le 16 ou le 60 pour le 6). Chacun a de nouveau ses propres horaires, et enregistrer l'onglet Horaires de travail ne crée plus une nouvelle ligne à chaque fois.

### Saisie des temps

* Sur téléphone, la vue mois affichait « Décembre 0026 » et, dans certaines langues, les liens des jours menaient au mauvais jour : le mois et les liens suivent maintenant le format de date de l'utilisateur.
* Une seule loupe de recherche, et le calendrier passe au-dessus du tableau.

## Testez les nouveautés maintenant

**Allez pointer sur un projet depuis l'application sur la démo : [https://demodoli.digirisk.com/](https://demodoli.digirisk.com/)**

## Comparaison des versions [23.3.0](https://github.com/Evarisk/DoliSIRH/compare/23.3.0...23.4.0) et 23.4.0

* [#910] [WorkingHours] fix: search the current working hours of the exact user [`86de4161`](https://github.com/Evarisk/DoliSIRH/commit/86de4161)
* [#908] [PWA] feat: pointer sur un projet seul, le temps va sur sa tâche SPJ_ reprise ou créée automatiquement [`300cc172`](https://github.com/Evarisk/DoliSIRH/commit/300cc172)
* [#906] [CI] add: contrôle du jeton CSRF dans l'intégration continue [`8271fbd2`](https://github.com/Evarisk/DoliSIRH/commit/8271fbd2)
* [#904] [TimeSpent] fix: day links and month name read from the display date format [`8bdc59b9`](https://github.com/Evarisk/DoliSIRH/commit/8bdc59b9)
* [#899] [TimeSpent] fix: une seule loupe de recherche, calendrier au-dessus du tableau [`b890f140`](https://github.com/Evarisk/DoliSIRH/commit/b890f140)
