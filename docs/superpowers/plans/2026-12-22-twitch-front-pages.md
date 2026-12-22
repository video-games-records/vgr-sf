# Twitch Front Pages Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Two public pages — "En direct" (one Twitch player + grid of live streams) and "Chaînes" (directory of active channels) — fed only by our database.

**Architecture:** The stream sync stamps `Stream.lastSeenAt` (and refreshes the title) on every pass; "live" = seen within 10 minutes on an active channel. Two localized web controllers in the Twitch context render Twig templates (namespace `Twitch`); a Stimulus controller swaps the single player iframe client-side.

**Tech Stack:** Symfony 8, Doctrine ORM 3, Twig, Bootstrap 5, Stimulus (AssetMapper), PHPUnit WebTestCase.

**Spec:** `docs/superpowers/specs/2026-12-22-twitch-front-pages-design.md`

## Global Constraints

- New Doctrine migration for this feature (do not edit `Version20261222080918`); generated with `doctrine:migrations:diff`, reviewed, validated with `make db-test`.
- Live window: 10 minutes; a stream is live only if its channel is active.
- Pages never call the Twitch API.
- Web controllers: class-level `#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]`, extend `AbstractLocalizedController`, public.
- Routes: `twitch_live` → `/twitch/live`, `twitch_channels` → `/twitch/channels`.
- Bootstrap classes only: no inline style, no `<style>`, no new SCSS.
- Front translations: new domain `Twitch` in 8 files `src/BoundedContext/Twitch/Presentation/Resources/translations/Twitch.{en,fr,de,es,it,ja,pt_BR,zh_CN}.yml`; menu labels in `SharedKernel.*.yml` (8 files).
- Player iframe: `https://player.twitch.tv/?channel=<login>&parent=<host>&muted=true`; thumbnail: `https://static-cdn.jtvnw.net/previews-ttv/live_user_<login>-440x248.jpg`.
- Commit messages in English; ask before each state-changing git command; `make qa` clean at the end.

## Review Focus

1. Several streams of one channel inside the window (restart) → the live page shows the channel once, newest stream. Test in Task 2.
2. `?channel=` naming a channel that is not live, unknown, or with odd characters → falls back to the top stream, no error, value never echoed unescaped. Test in Task 2.
3. Inactive channel with a fresh stream → absent from both pages. Tests in Tasks 2 and 3.
4. Channel never streamed → listed after the others with "never", not crashing on a null last stream. Test in Task 3.
5. `?page=` beyond the last page or `?type=` unknown → valid page (empty list / falls back to `all`), no 500. Test in Task 3.

---

### Task 1: `lastSeenAt` + sync refresh

**Files:**
- Modify: `src/BoundedContext/Twitch/Domain/Entity/Stream.php`
- Modify: `src/BoundedContext/Twitch/Application/Service/StreamSynchronizer.php`
- Create: `migrations/Version<timestamp>.php` (generated)
- Test: `tests/BoundedContext/Twitch/Integration/Application/StreamSynchronizerTest.php`

**Interfaces:**
- Produces: `Stream::getLastSeenAt(): ?DateTime`, `setLastSeenAt(?DateTime): static` (column `last_seen_at`, nullable, indexed); `Stream::LIVE_WINDOW_MINUTES = 10` (public const int).

- [ ] **Step 1: Write the failing tests:**
  - `testStampsTheLastSeenDateOfNewStreams` → after a sync, `getLastSeenAt()` not null and within the last minute.
  - `testRefreshesTheTitleAndLastSeenDateOfAKnownStream` → set the stored stream's `lastSeenAt` to 1 hour ago, sync again with title `'New title'` → title updated, `lastSeenAt` within the last minute, game unchanged even when the API returns another `game_id`.
- [ ] **Step 2: Run** `php bin/phpunit tests/BoundedContext/Twitch/Integration/Application/StreamSynchronizerTest.php` — FAIL.
- [ ] **Step 3: Implement** field + index (`#[ORM\Index(columns: ['last_seen_at'])]`), set `lastSeenAt = $now` on create and update, title refreshed (`mb_substr(..., 0, 255)`, only if non-empty). Generate the migration, review it (only `pnt_stream`), `make db-test`.
- [ ] **Step 4: Run** the test file — PASS.
- [ ] **Step 5: Commit** `feat(twitch): record when a stream was last seen live`.

### Task 2: "En direct" page

**Files:**
- Modify: `src/BoundedContext/Twitch/Infrastructure/Doctrine/Repository/StreamRepository.php`
- Modify: `config/packages/twig.yaml` (namespace `Twitch` → `src/BoundedContext/Twitch/Presentation/Resources/views`)
- Create: `src/BoundedContext/Twitch/Presentation/Web/Controller/LiveController.php`
- Create: `src/BoundedContext/Twitch/Presentation/Resources/views/live.html.twig`
- Create: `assets/controllers/twitch_player_controller.js`
- Create: `src/BoundedContext/Twitch/Presentation/Resources/translations/Twitch.{en,fr,de,es,it,ja,pt_BR,zh_CN}.yml`
- Test: `tests/BoundedContext/Twitch/Functional/Web/LiveTest.php`

**Interfaces:**
- Consumes: `Stream::LIVE_WINDOW_MINUTES`, `Stream::getLastSeenAt()`.
- Produces: `StreamRepository::findLive(): list<Stream>` — one stream per channel (the newest by `startedAt`, then id), channel active, `lastSeenAt >= now - LIVE_WINDOW_MINUTES`, ordered by `viewerCount` desc; channel, game and channel.player fetch-joined. Task 3 uses it to flag live channels.

Template (decided): `extends '@SharedKernel/base.html.twig'`, `trans_default_domain 'Twitch'`. Top: `div.ratio.ratio-16x9` with the iframe of the selected stream; under it channel name, game, title, viewers, profile link (`vgr_player_profile_overview` with `id`/`slug` of the player) if any. Grid `row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3` of `card`s (thumbnail `card-img-top`, channel, game · viewers). Each card is a `button`/link with `data-action="twitch-player#select"` and `data-twitch-player-*-param` values (login, name, game, title, viewers, profile URL); the card also links to `?channel=<login>` so it works without JS. Empty state: `alert alert-info` + link to `twitch_channels`.

Stimulus `twitch-player`: targets `frame`, `name`, `game`, `title`, `viewers`, `profile`; `select(event)` rebuilds the iframe `src` with `event.params.login`, keeping `parent` from `window.location.hostname`, updates the texts, hides `profile` when empty, prevents the link navigation.

Translation keys (domain `Twitch`): `live.title`, `live.empty`, `live.see_channels`, `live.viewers`, `live.player_profile`, `live.watch_on_twitch`.

- [ ] **Step 1: Write the failing tests** (`LiveTest extends AbstractWebTestCase` from `tests/SharedKernel/Functional/Web`, entities created like `PartnerAndTwitchAdminTest::createEntities`, unique suffix):
  - `testShowsTheLiveStreamsMostViewedFirst` → two live channels (viewers 10 and 50) → 200, the iframe `src` contains `channel=<login50>`, both logins in the grid, `<login50>` before `<login10>`.
  - `testHidesOldStreamsAndInactiveChannels` → one stream seen 30 min ago, one on an inactive channel seen now → neither login in the page.
  - `testShowsAChannelOnceWhenItRestarted` → two streams of one channel seen now → login appears in exactly one card (count `.card` elements with that login = 1).
  - `testPreselectsTheRequestedChannel` → `?channel=<login10>` → iframe on `<login10>`; `?channel=<script>` and `?channel=unknown` → iframe on top stream, 200, raw `<script>` absent.
  - `testShowsAMessageWhenNobodyIsLive` → deactivate every channel inside the test transaction (`UPDATE pnt_channel SET is_active = 0`), request the page → `.alert-info` present, link to `/en/twitch/channels`, no iframe.
  - `testPageIsTranslated` → `/fr/twitch/live` → no raw `live.` key in content.
- [ ] **Step 2: Run** `php bin/phpunit tests/BoundedContext/Twitch/Functional/Web/LiveTest.php` — FAIL (404).
- [ ] **Step 3: Implement** repository method, twig namespace, controller (`#[Route('/twitch/live', name: 'twitch_live')]`, reads `channel` query string, picks the matching live stream or the first), template, Stimulus controller, 8 translation files.
- [ ] **Step 4: Run** the test file — PASS.
- [ ] **Step 5: Commit** `feat(twitch): add the live streams page`.

### Task 3: "Chaînes" page

**Files:**
- Create: `src/BoundedContext/Twitch/Application/Service/ChannelDirectory.php`
- Modify: `src/BoundedContext/Twitch/Infrastructure/Doctrine/Repository/StreamRepository.php`
- Create: `src/BoundedContext/Twitch/Presentation/Web/Controller/ChannelListController.php`
- Create: `src/BoundedContext/Twitch/Presentation/Resources/views/channels.html.twig`
- Modify: the 8 `Twitch.*.yml`
- Test: `tests/BoundedContext/Twitch/Functional/Web/ChannelListTest.php`

**Interfaces:**
- Consumes: `StreamRepository::findLive()`, `ChannelRepository::findActive()`.
- Produces:
  - `StreamRepository::findLastByChannel(): array<int, Stream>` — newest stream per channel id (one query, `MAX(id)` per channel subquery), game fetch-joined.
  - `ChannelDirectory::list(string $type, int $page): array{items: list<array{channel: Channel, lastStream: ?Stream, live: bool}>, page: int, pages: int}` with `PER_PAGE = 50`; `$type` in `all|players|community` (anything else → `all`); players = `getPlayer() !== null`, community = `isCommunity()`. Sort: live first, then last stream `startedAt` desc (never streamed last), then name. Pagination with `array_slice` (channels are few); `$page` clamped to `1..max(1, pages)`.

Template: `trans_default_domain 'Twitch'`; `nav nav-pills` filter (Toutes/Joueurs/Communauté) keeping `type`; `list-group` rows: live `badge text-bg-danger` linking to `twitch_live` with `channel`, channel name → `https://www.twitch.tv/<login>` (`target="_blank" rel="noopener"`), player profile link or `badge text-bg-secondary` community, last stream date (`|format_date` if intl-extra is installed, else `|date('d/m/Y')`) + game, or "never". Pagination like `@Article/article/_pagination.html.twig` (copy the markup into the Twitch template if it is not reusable).

Translation keys: `channels.title`, `channels.filter.all`, `channels.filter.players`, `channels.filter.community`, `channels.live`, `channels.community`, `channels.last_stream`, `channels.never`, `channels.empty`.

- [ ] **Step 1: Write the failing tests:**
  - `testListsActiveChannelsLiveFirst` → channels A (last stream 2 days ago), B (live now), C (never streamed), D inactive → B before A before C; D absent; B row has the live badge linking to `/en/twitch/live?channel=<B>`.
  - `testFiltersPlayersAndCommunity` → channel with player and community channel → `?type=players` shows only the first, `?type=community` only the second, `?type=bogus` shows both.
  - `testLinksToThePlayerProfile` → player channel row contains the player's profile URL.
  - `testPageOutOfRangeIsValid` → `?page=999` → 200.
  - `testPageIsTranslated` → `/fr/twitch/channels` → no raw `channels.` key.
- [ ] **Step 2: Run** `php bin/phpunit tests/BoundedContext/Twitch/Functional/Web/ChannelListTest.php` — FAIL.
- [ ] **Step 3: Implement** repository method, `ChannelDirectory`, controller (`#[Route('/twitch/channels', name: 'twitch_channels')]`), template, translations.
- [ ] **Step 4: Run** — PASS.
- [ ] **Step 5: Commit** `feat(twitch): add the Twitch channels page`.

### Task 4: Menu entries

**Files:**
- Modify: `src/SharedKernel/Presentation/Resources/views/base.html.twig` (after the Videos `nav-item`)
- Modify: `src/SharedKernel/Presentation/Resources/views/components/_mobile_menu_offcanvas.html.twig` (after the Videos link)
- Modify: `src/SharedKernel/Resources/translations/SharedKernel.{en,fr,de,es,it,ja,pt_BR,zh_CN}.yml` (`navigation.twitch_live`, `navigation.twitch_channels`)
- Test: `tests/SharedKernel/Functional/Web/HomeTest.php`

Desktop: a `nav-item dropdown` "Twitch" (`bi bi-twitch`) with two `dropdown-item`s — `navigation.twitch` + the two keys above. Mobile: two `list-group-item`s.

- [ ] **Step 1: Write the failing test** `testMenuLinksToTheTwitchPages` → GET `/en` → content contains `/en/twitch/live` and `/en/twitch/channels`.
- [ ] **Step 2: Run** `php bin/phpunit tests/SharedKernel/Functional/Web/HomeTest.php` — FAIL.
- [ ] **Step 3: Implement** menus and the 3 keys (`navigation.twitch`, `navigation.twitch_live`, `navigation.twitch_channels`) in the 8 files.
- [ ] **Step 4: Run** — PASS.
- [ ] **Step 5: Commit** `feat(twitch): link the Twitch pages from the menu`.

### Task 5: Final checks

- [ ] Run the `i18n-sync` skill on the `Twitch` and `SharedKernel` domains — no missing key.
- [ ] `make db-test`, `php bin/phpunit tests/BoundedContext/Twitch tests/SharedKernel`, `make qa` — all clean.
- [ ] Run the migration on the local dev DB (`doctrine:migrations:migrate`) and open both pages in the browser.
