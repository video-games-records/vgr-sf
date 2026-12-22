# Pages front Twitch : chaînes suivies et streams en direct

## Intention

Donner aux visiteurs deux pages publiques autour des chaînes Twitch suivies par VGR :
regarder les streams en cours directement sur le site, et découvrir les chaînes (joueurs
et communauté). S'appuie sur la synchro existante (`vgr:twitch:update-streams`, toutes les
5 min) et sur le lien `Channel → Player` livré le 2026-12-22.

## Objectifs

- Page **« En direct »** : un seul lecteur Twitch + une grille des streams en cours ; un clic
  sur une carte change le stream du lecteur sans recharger la page.
- Page **« Chaînes »** : liste des chaînes actives, en direct d'abord, avec dernier stream.
- Liens dans le menu (desktop + mobile), à côté des vidéos.

## Non-objectifs

- Temps réel : un décalage jusqu'à ~5 min (fréquence de la synchro) est accepté.
- Avatar de chaîne (appel API `users` supplémentaire), rafraîchissement automatique de la page.
- Lien vers la chaîne sur le profil joueur : plus tard.

## Anti-objectifs

- Plusieurs lecteurs sur la page : un seul lecteur, quel que soit le nombre de streams.
- Appel à l'API Twitch au rendu d'une page : les pages ne lisent que notre base.

## Approches envisagées

- **A — retenue : `lastSeenAt` sur `Stream`**, mis à jour par la synchro à chaque passage où
  le stream est vu en direct ; « en direct » = vu il y a moins de 10 min. Pages rapides,
  indépendantes de Twitch ; décalage max ~5 min.
- B — interroger Twitch au rendu (cache 1–2 min) : quasi temps réel, mais dépendance à l'API
  à chaque affichage et doublon avec la synchro. Écartée.
- Flag « en direct » sur `Channel` remis à zéro à chaque synchro : équivalent à A avec un état
  de plus à maintenir. Écartée.

## Conception

### Données

- `Stream.lastSeenAt` (datetime, nullable pour les lignes existantes) : renseigné à la création
  et à chaque passage de `StreamSynchronizer` où le stream est vu. **Nouvelle migration**
  dédiée à cette feature *(mon choix : `Version20261222080918` n'est pas déployée mais elle
  appartient à la feature précédente et est déjà jouée en local)*.
- Stream déjà connu revu par la synchro : en plus du pic de spectateurs, le **titre** est mis
  à jour (le streamer le change en cours de route). Le **jeu reste celui de la création**
  *(mon choix : garder l'historique par jeu de l'admin ; un changement de catégorie en cours
  de stream reste affiché avec le jeu initial)*.
- Stream sans catégorie : déjà ignoré par la synchro, donc une chaîne en direct sans
  catégorie n'apparaît pas en direct *(accepté)*.
- Si une chaîne a plusieurs streams dans la fenêtre (redémarrage), seul le plus récent est
  affiché *(mon choix)*.
- Fenêtre « en direct » : 10 min *(mon choix : 2 passages de synchro de marge)*, en constante.
- Un stream n'est en direct que si sa chaîne est **active**.

### Page « En direct » — `/{_locale}/twitch/live`

```
┌─────────────────────────────────────────────┐
│  [ Lecteur Twitch : stream sélectionné ]    │
│  Chaîne · Jeu · Titre · 👁 N · ↗ Profil VGR │
└─────────────────────────────────────────────┘
 [vignette]  [vignette]  [vignette]  [vignette]
 Chaîne      Chaîne      Chaîne      Chaîne
 Jeu · 👁 N  Jeu · 👁 N  ...
```

- Streams en direct triés par spectateurs décroissants ; le lecteur montre par défaut le
  premier, ou celui de la chaîne passée en `?channel=<login>` si elle est en direct.
- Lecteur : iframe `https://player.twitch.tv/?channel=<login>&parent=<host>&muted=true`
  (même principe que la page vidéo existante).
- Vignettes : `https://static-cdn.jtvnw.net/previews-ttv/live_user_<login>-440x248.jpg`
  (aucun appel API ni stockage).
- Carte : vignette, chaîne, jeu, spectateurs (pic enregistré), lien profil VGR si la chaîne a
  un joueur. Un clic change l'iframe et les infos sous le lecteur (contrôleur Stimulus).
- Aucun stream : message + lien vers la page « Chaînes ».

### Page « Chaînes » — `/{_locale}/twitch/channels`

```
Chaînes Twitch                     [Toutes | Joueurs | Communauté]
🔴 EN DIRECT  speedrunner   ↗ Speedy (profil VGR)   Super Game
              fan_retro     ↗ Retro                 dernier stream : 18/12 · Zelda
              vgr_officiel  Communauté              dernier stream : 02/12 · Mario
```

- Chaînes **actives** uniquement ; nom → lien `https://www.twitch.tv/<login>` ; lien profil
  VGR (`vgr_player_profile_overview`) si joueur, sinon badge « Communauté » si `isCommunity`.
- Badge « En direct » → page « En direct » avec `?channel=<login>`.
- Dernier stream : date (`startedAt`) et jeu du stream le plus récent de la chaîne ;
  « jamais » si aucun.
- Tri : en direct d'abord, puis dernier stream décroissant, puis nom.
- Filtre `?type=all|players|community` *(mon choix : « Joueurs » = chaîne liée à un joueur,
  « Communauté » = `isCommunity`)*.
- Pagination à 50 par page *(mon choix)*.

### Intégration au site

- Namespace Twig `Twitch` à ajouter dans `config/packages/twig.yaml` (le chemin de traductions
  Twitch est déjà enregistré dans `translation.yaml`).
- Contexte `Twitch` : `Presentation/Web/Controller/` (préfixe `/{_locale}` au niveau classe,
  comme exigé par CLAUDE.md), templates `Presentation/Resources/views/` sous un nouveau
  namespace Twig `Twitch`, contrôleur Stimulus `assets/controllers/twitch_player_controller.js`.
- Styling : Bootstrap 5 uniquement (cards, grid, badges, ratio `ratio-16x9` pour le lecteur).
- Traductions front : nouveau domaine `Twitch` en **8 langues** (`Twitch.{en,fr,de,es,it,ja,pt_BR,zh_CN}.yml`) ;
  libellés de menu dans les fichiers où vivent déjà ceux du menu.
- Menu : entrées « En direct » et « Chaînes » près de « Vidéos », desktop (`base.html.twig`)
  et mobile (`_mobile_menu_offcanvas.html.twig`).
- Accès public (pas de `IsGranted`).

## Laissé au builder

- Requêtes (DQL) pour « en direct » et « dernier stream par chaîne » ; index éventuel sur
  `lastSeenAt`.
- Forme exacte du menu (dropdown ou deux liens), balises SEO (`hreflang`) en suivant la page vidéos.
