# Lier une chaîne Twitch (`Channel`) à un joueur (`Player`)

## Intention

Un joueur saisit sa chaîne Twitch depuis son profil ; elle devient automatiquement un
`Channel` suivi par la synchro des streams et rattaché à ce joueur. L'admin peut toujours
ajouter des chaînes à la main (communautaires ou non, sans joueur) et peut désactiver une
chaîne qui ne respecte pas le règlement.

## Objectifs

- Une chaîne a 0 ou 1 joueur ; un joueur a 0 ou 1 chaîne.
- La saisie du joueur est suivie **sans validation préalable** (modération a posteriori).
- Une chaîne inactive n'est plus synchronisée.
- Les valeurs `player.twitch` déjà saisies en prod sont rattachées à des `Channel`.

## Non-objectifs

- Affichage public (chaîne / « en live » sur la page joueur) : hors périmètre, à faire ensuite.
- Preuve de propriété de la chaîne (OAuth Twitch).
- Retrait du champ `Player.twitch`.

## Approches envisagées

1. **Retenue — garder `Player.twitch` comme saisie, synchroniser `Channel` derrière.**
   Aucun changement côté formulaire de profil, traductions ni admin Player ; un listener
   maintient le `Channel` lié. Information dupliquée, mais rôles clairs : `Player.twitch`
   = saisie du joueur, `Channel` = chaîne suivie.
2. Supprimer `Player.twitch`, le profil édite directement le `Channel`. Source unique,
   mais migration des données + retrait du champ, des filtres/listes admin et des
   libellés 8 langues, pour un résultat identique. Écartée.

Les relations cross-contexte sont autorisées : `Channel` référence directement `Player`.

## Conception

### Modèle (`Twitch/Domain/Entity/Channel`)

- `player` : `OneToOne` nullable vers `Player`, unique, `onDelete: SET NULL`.
- `isActive` : booléen, défaut `true` *(mon choix : booléen plutôt qu'enum de statut, suffisant
  pour « inactif si non conforme au règlement »)*.
- Une seule migration Doctrine pour la feature (colonnes + FK + reprise des données).

### Synchronisation `Player.twitch` → `Channel` (listener dans le contexte Twitch)

Déclenché à la création / modification d'un `Player` quand `twitch` change
(profil joueur ou admin Player) :

- **Normalisation** : on extrait le pseudo d'une éventuelle URL (`https://www.twitch.tv/xxx/`
  → `xxx`), trim, minuscules. Valeur invalide (hors `[a-z0-9_]{4,25}`) → traitée comme vide
  *(mon choix)*.
- **Pas de chaîne liée au joueur** :
  - le pseudo existe déjà comme `Channel` sans joueur → on lui rattache le joueur et on la
    **réactive** (un joueur qui avait vidé son champ puis le remet est de nouveau suivi) ;
  - le pseudo existe déjà, lié à un **autre** joueur → on ne fait rien, l'admin tranche
    *(mon choix : premier arrivé garde la chaîne, pas d'erreur de formulaire)* ;
  - sinon → création d'un `Channel` (`name` = `username` = pseudo, actif, non communautaire).
- **Chaîne déjà liée au joueur, pseudo modifié** → mise à jour du `username` (l'historique
  des streams est conservé). Le renommage ne modifie pas le statut : une chaîne désactivée
  par l'admin reste désactivée si le joueur change de pseudo.
- **Champ vidé** → le `Channel` est détaché du joueur et désactivé *(mon choix : pour ne pas
  continuer à suivre une chaîne que plus personne ne revendique)* ; il n'est pas supprimé
  (historique des streams).

### Synchro des streams

`StreamSynchronizer` ne prend que les chaînes actives.

### Admin `ChannelAdmin`

- Formulaire : `player` (autocomplete, optionnel) + `isActive`.
- Liste / filtres / fiche : `player`, `isActive` (éditable en liste).
- Traductions admin en `en` + `fr` uniquement.

### Reprise des données existantes

Les `player.twitch` non vides en prod sont passés par la même normalisation et rattachés
(ou créés) selon les règles ci-dessus, en une fois. Les conflits (même chaîne pour deux
joueurs, valeur invalide) sont listés pour traitement manuel.

## Laissé au builder

- Mécanique Doctrine du listener (onFlush / entity listener) et service partagé avec la reprise.
- Forme de la reprise : SQL dans la migration ou commande console one-shot.
