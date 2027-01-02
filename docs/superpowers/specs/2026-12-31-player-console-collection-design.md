# Collection de consoles du joueur

## Intention

Retrouver la liste de consoles possédées qui existait sur la v6 (onglet « Mes plateformes »,
table `vgr_membre_plateforme`), avec en plus un ordre de préférence et une photo facultative.
La photo est **informative** : l'émulation non officielle étant interdite, un admin qui valide
des preuves peut aller sur le profil du joueur et voir s'il a mis une photo de sa console.

## Hors périmètre

- Aucun workflow : pas de statut, pas de validation, pas de notification.
- Aucun lien avec les scores ni les preuves, y compris pas de suggestion tirée des scores.
- Pas de collection de jeux. Le champ texte libre « Collection » du profil reste tel quel.
- Pas de badge, ni de statistique « X joueurs possèdent cette console ».

## Approches

- **A. Page « Mes consoles » dédiée : retenue.** Ajout, photo et ordre se gèrent console par
  console ; une photo refusée ne fait rien perdre. Coût : un peu plus de code et SortableJS.
- **B. Tout dans « Modifier mon profil » (cases à cocher, comme la v6) : écartée.** Rapide pour
  cocher 15 consoles, mais lourd avec les photos, et une erreur oblige à resélectionner les fichiers.

Réutiliser `vgr_player_platform` (statistiques de scores) ou `Proof` (lié à un record et à un
statut) est exclu.

## Conception

### Données (contexte Core)

Entité `PlayerConsole`, table `vgr_player_console` :

| Champ | Détail |
|---|---|
| `id` | auto-incrément |
| `player_id` | non nul, suppression en cascade |
| `platform_id` | non nul |
| `position` | entier, 1 = favorite |
| `comment` | 255 caractères, facultatif, texte brut échappé à l'affichage |
| `picture` | nom de fichier, facultatif |
| `created_at`, `updated_at` | dates automatiques |

Unicité sur (`player_id`, `platform_id`). Une seule migration, générée par `doctrine:migrations:diff`.

### Page « Mes consoles »

- `/{_locale}/my-consoles`, `ROLE_USER`, liens dans le menu utilisateur (bureau et mobile).
- Ajouter une console : liste des plateformes `ACTIF` pas encore ajoutées ; elle arrive en dernier.
- Modifier : commentaire, ajout, remplacement ou suppression de la photo.
- Retirer une console : supprime aussi sa photo ; les positions sont renumérotées.
- Classer : glisser-déposer (contrôleur Stimulus + SortableJS), enregistré à chaque déplacement.
- Chaque action vérifie le jeton CSRF et que la console appartient au joueur connecté.
- Le classement refuse une liste d'identifiants qui ne correspond pas exactement à celle du joueur.

### Photo

- JPG ou PNG, 5 Mo maximum. Pas de GIF : `PictureUploadManager` les stocke sans réencodage.
- `PictureUploadManager` sur `picture.storage`, dossier `player-console/{idJoueur}`. Le réencodage
  redimensionne et retire les métadonnées, dont la position GPS.
- Nom de fichier unique généré : ajouter un paramètre facultatif à `upload()`, qui utilise
  aujourd'hui le nom d'origine (collisions, et nom du fichier du joueur rendu public).
- Au remplacement, l'ancien fichier est supprimé après l'enregistrement en base.
- Texte d'aide : la photo est publique ; ajouter un papier avec son pseudo est conseillé.

### Profil public

- Onglet « Consoles » : `/{_locale}/player/{id}-{slug}/consoles`, visible par tous.
- Cartes Bootstrap dans l'ordre du joueur : image de la plateforme, nom, commentaire, photo cliquable.
- Une console devenue `INACTIF` reste affichée. Message dédié si la collection est vide.

### Traductions et tests

- Clés ajoutées dans les 8 langues (domaines front).
- Tests : ajout, doublon refusé, classement, retrait et renumérotation, accès à la console d'un
  autre joueur refusé, envoi de photo valide et invalide, affichage du profil public.
- `make db-test` puis `make qa`.

## Laissé au développeur

Découpage des contrôleurs, noms des clés de traduction, détail de la mise en page Bootstrap.
