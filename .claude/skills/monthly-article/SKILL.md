---
name: monthly-article
description: Propose l'article mensuel de VGR (nouveautés et corrections visibles par les joueurs) à partir des commits déployés dans le mois, puis crée le brouillon en prod après accord.
argument-hint: "[YYYY-MM]"
disable-model-invocation: true
---

Article mensuel des nouveautés de VGR pour les joueurs. Mois demandé : « $ARGUMENTS » (vide = mois en cours).
Si une période plus longue est demandée, `START` est le premier jour du premier mois et `END` le dernier jour du dernier mois.

## Règles strictes

- Ne rien créer en prod sans l'accord explicite de l'utilisateur sur le texte final.
- L'article est créé en brouillon. Ne jamais le publier : cela se fait depuis l'admin.
- Ne jamais mentionner une faille ou une correction de sécurité dans l'article.
- N'annoncer que ce qui est déployé.

## 1. Lister les commits déployés dans le mois

Le déploiement est manuel : on part des déploiements réussis, pas des dates de commit.

```bash
MONTH=2026-12   # le mois demandé
START="$MONTH-01"; END=$(date -d "$START +1 month -1 day" +%F)
sha() { gh run list --workflow=deploy.yml --status=success --limit 1 --json headSha --jq '.[0].headSha // empty' "$@"; }
FROM=$(sha --created="<$START"); TO=$(sha --created="$START..$END")
echo "FROM=$FROM TO=$TO"
git fetch -q
git log --no-merges --reverse --date=short --format='%h %ad %s' "$FROM..$TO"
```

- `TO` vide : rien n'a été déployé ce mois-là, le dire et s'arrêter.
- `FROM` vide (historique GitHub expiré) : utiliser `git log --since="$START" "$TO"` et le signaler.
- Signaler aussi les commits pas encore déployés (`git log --oneline "$TO..origin/dev"`) si le mois est en cours : un déploiement avant l'article permettrait de les inclure.

## 2. Trier

Question à se poser pour chaque commit : **un joueur le remarquerait-il en utilisant le site ?**

| Garder | Écarter |
|--------|---------|
| Nouvelle page, nouveau bloc, nouveau badge | Mises à jour (Symfony, npm…), CI, déploiement, tests, refactoring |
| Règle du jeu modifiée (scores, preuves, classements, équipes) | Admin, outils et fonctions réservés à l'équipe |
| Bug que des joueurs ont pu voir | Sécurité, base de données, documentation interne |
| Lenteur corrigée, si elle se ressentait | Bug introduit et corrigé dans le même mois |

- Le préfixe du commit ne suffit pas : un `feat` peut être réservé à l'équipe, un `docs(faq)` peut concerner les joueurs.
- Message ambigu : lire le diff (`git show <sha>`) pour savoir qui voit le changement, où, et sous quelles conditions. Ne rien affirmer qui n'a pas été vérifié dans le code.
- Lire les titres des articles déjà publiés en prod (`pna_article`, lecture seule) et ne pas réannoncer ce qui a déjà eu le sien.
- Regrouper les commits d'une même fonctionnalité en un seul point, décrit dans son état final.
- Si le tri ne laisse presque rien, le dire et proposer d'attendre le mois suivant plutôt que de meubler.

## 3. Rédiger

En anglais et en français (`en` est obligatoire ; ajouter d'autres langues seulement sur demande).

- Titre : `What's new on VGR – December 2026` / `Les nouveautés de VGR – Décembre 2026`.
- Une phrase d'introduction, puis « Nouveautés », puis « Corrections » (section omise si vide). La nouveauté la plus intéressante en premier.
- Chaque point dit ce que le joueur peut faire ou ce qui change pour lui, et où le trouver. Une ou deux phrases, sans jargon ni nom de classe, de commit ou d'outil.
- Reprendre les termes affichés sur le site (fichiers `*.en.yml` et `*.fr.yml` des traductions).
- Finir par une courte invitation à donner son avis.
- HTML simple comme les articles existants : `<p>`, `<strong>`, `<ul>`, `<li>`, `<a>`. Ni style, ni classe, ni script.
- La version française est écrite naturellement, pas traduite mot à mot.

| Commit | Dans l'article |
|--------|----------------|
| `feat(group): list every player tied for first place in the top scores` | En cas d'égalité, tous les joueurs à la première place sont désormais affichés dans les meilleurs scores. |
| `chore(deps): update Composer and npm dependencies` | *(écarté)* |

## 4. Faire valider

Afficher dans la réponse :

1. l'article en français puis en anglais, en texte lisible (pas en HTML brut) ;
2. la liste courte des commits écartés qui pourraient se discuter, avec la raison ;
3. les points incertains, s'il y en a.

Appliquer les corrections demandées, puis demander l'accord pour créer le brouillon en prod.

## 5. Créer le brouillon

Écrire `article.json` dans le scratchpad de la session avec l'outil Write :

```json
{"en": {"title": "...", "content": "<p>...</p>"}, "fr": {"title": "...", "content": "<p>...</p>"}}
```

Puis l'envoyer par l'entrée standard :

```bash
jq -e . <scratchpad>/article.json > /dev/null \
  && ssh vps-vgr 'cd /home/vgr/www/vgr && php bin/console app:article:create --author=magicbart' < <scratchpad>/article.json
```

La commande n'est pas idempotente : si la connexion coupe, vérifier dans l'admin que le brouillon n'existe pas avant de relancer.

Donner le numéro du brouillon créé et rappeler qu'il reste à le relire et à le publier depuis l'admin.
