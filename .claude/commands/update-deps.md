Mise à jour des dépendances PHP (Composer) et JS (npm + importmap), avec résumé des failles de sécurité corrigées. $ARGUMENTS

Règles strictes :

- Ne PAS committer : je relis et je committe moi-même (demande confirmation avant toute commande Git qui modifie l'état).
- Rester dans les contraintes de version actuelles (`composer.json` / `package.json`) : pas de montée de version majeure sans me demander.
- Ne jamais lancer `npm audit fix --force`.
- Si `$ARGUMENTS` contient `php` ou `js`, ne traiter que cet écosystème.

## Étape 1 : État avant mise à jour (audit initial)

Sauvegarde l'état de départ dans le scratchpad de la session (pas dans le projet) :

1. `composer audit --format=json > <scratchpad>/composer-audit-before.json` (le code retour non nul est normal s'il y a des failles)
2. `npm audit --json > <scratchpad>/npm-audit-before.json`
3. `php bin/console importmap:audit --format=json > <scratchpad>/importmap-audit-before.json` (si des paquets sont dans `importmap.php`)
4. `composer outdated --direct --format=json > <scratchpad>/composer-outdated.json`
5. `npm outdated --json > <scratchpad>/npm-outdated.json`
6. Copie `composer.lock` et `package-lock.json` dans le scratchpad pour pouvoir comparer les versions.

## Étape 2 : Mises à jour

1. **PHP** : `composer update --with-all-dependencies --no-interaction`
2. **JS npm** : `npm update`
3. **JS importmap** : `php bin/console importmap:update` puis `php bin/console importmap:install`
4. Si un paquet vulnérable n'est pas corrigé parce que le correctif nécessite une version hors contrainte (majeure), **ne pas forcer** : le noter pour le résumé.

## Étape 3 : État après mise à jour

1. Relance les 3 audits (`composer audit`, `npm audit`, `importmap:audit`) vers des fichiers `*-after.json`.
2. Compare les versions avant/après :
   - PHP : `git diff composer.lock` (ou comparaison des `packages[].version` avec la copie sauvegardée)
   - JS : `git diff --stat package-lock.json importmap.php` + comparaison des versions des dépendances directes

## Étape 4 : Vérification

1. `php bin/console cache:clear` doit passer sans erreur.
2. `make qa` (phpcs + phpstan) : signale les nouvelles erreurs liées aux mises à jour (ne corrige que si c'est trivial, sinon me le signaler).
3. `npm run build` doit compiler sans erreur.
4. `make test` si le temps le permet ; signale les échecs avec la sortie, sans masquer.

## Étape 5 : Résumé (en français)

Produis un rapport structuré :

### 🔒 Failles de sécurité corrigées
Tableau : écosystème | paquet | version avant → après | CVE / advisory (ID GHSA/CVE) | sévérité | titre court.
Construit en comparant les audits *before* et *after* : une faille présente avant et absente après = corrigée.

### ⚠️ Failles restantes
Tableau identique pour les failles encore présentes, avec la raison (correctif uniquement en version majeure, pas de correctif disponible, dépendance transitive bloquée…) et l'action recommandée.

### 📦 Paquets mis à jour
- Dépendances directes PHP et JS : version avant → après (signaler les mineures notables, ex. Symfony 7.x → 7.y).
- Nombre de dépendances transitives mises à jour (sans les lister toutes).

### ⬆️ Mises à jour majeures disponibles (non appliquées)
Liste issue de `composer outdated` / `npm outdated`, à traiter séparément.

### ✅ Vérifications
Résultat de cache:clear, `make qa`, `npm run build`, tests — avec la sortie exacte en cas d'échec.

Si aucune faille n'était présente avant, dis-le clairement (« Aucune faille connue avant ni après la mise à jour »).
