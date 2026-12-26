# Monthly article skill

## Why
Tell the players every month what is new and what was fixed on VGR, without writing the article by hand.

## Approaches
- **Project skill (chosen)**: sorting commits and writing for players needs judgement; reuses `app:article:create`.
- PHP command: could list the commits, but neither sort nor write.
- Scheduled task: would need unattended access to production.

## Design
- `/monthly-article [YYYY-MM]`, current month by default, in `.claude/skills/monthly-article/`.
- Commit range: last successful deployment before the month to the last one of the month, so only
  what is live gets announced.
- Kept: what a player would notice. Left out: technical work, admin features, security fixes.
- The article (English and French) is shown for approval, then created as a draft in production.

## Non-goals
Publishing, running unattended, translating into the six other languages by default.
