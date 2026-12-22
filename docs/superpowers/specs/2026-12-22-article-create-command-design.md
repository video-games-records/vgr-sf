# Article creation command

## Why
Let Claude (or any script with SSH access) submit a VGR article without raw SQL, which would bypass
the Doctrine listeners (slug, publication date, news cache) and validation.

## Approaches
- **Console command (chosen)**: goes through Doctrine, testable, exposes nothing new on the web.
- API endpoint + JWT: usable without SSH, but a write endpoint and a token to secure.
- MCP server: usable from claude.ai, but a server to maintain. It can reuse `ArticleDraftCreator` later.

## Design
- `ArticleDraftCreator` (Application/Service) validates the translations and persists the article.
- `app:article:create [file] --author=<username>` reads JSON from a file, or stdin by default:
  `{"en": {"title": "...", "content": "<p>...</p>"}, "fr": {...}}`
- `en` is required (slug and display fallback); the 7 other locales are optional.
- Rejected, with nothing written: unknown author or locale, blank title or content, title over
  255 characters, invalid JSON.
- Always created as `UNDER CONSTRUCTION`. There is no publish option: a human reviews the HTML
  (rendered with `|raw`) and publishes from the admin.

## Non-goals
Publishing, editing existing articles, uploading images.
