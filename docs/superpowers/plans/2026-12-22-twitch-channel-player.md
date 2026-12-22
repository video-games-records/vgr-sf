# Twitch Channel ↔ Player Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn the free-text `Player.twitch` into a followed `Channel` linked to the player, with an admin-managed active flag.

**Architecture:** `Channel` gets a nullable unidirectional `OneToOne` to `Player` and an `isActive` flag. A `ChannelLinker` service (Twitch context) applies the linking rules for one player; a Doctrine listener calls it after a flush when `Player.twitch` changed, and a one-shot console command calls it for existing players. `StreamSynchronizer` only reads active channels.

**Tech Stack:** Symfony, Doctrine ORM + migrations, Sonata Admin, PHPUnit (KernelTestCase + Foundry `PlayerFactory`, DAMA transactions).

**Spec:** `docs/superpowers/specs/2026-12-21-twitch-channel-player-design.md`

## Global Constraints

- Cross-context relation `Channel → Player` is allowed; code lives in `src/BoundedContext/Twitch/`.
- One Doctrine migration for the feature, generated with `php bin/console doctrine:migrations:diff`, reviewed (FK `ON DELETE SET NULL`, utf8mb4_unicode_ci), validated by `make db-test`.
- Admin translations (`TwitchAdmin.*.yml`) only in `en` and `fr`.
- Linker sets `isActive` to `false` when it detaches a channel and to `true` when it attaches an existing unowned one; a rename never changes it.
- Stored logins are lowercase; lookups of existing channels are case-insensitive (old admin rows may be mixed case).
- No Foundry `ResetDatabase` in tests (`use Factories` only).
- Commit messages in English; never commit `.claude/feature-status/`; ask before each git command that changes state.
- `make qa` clean at the end.

## Review Focus

1. Player saves the profile without touching `twitch` (or any other Player update, e.g. ranking jobs) → no channel query, no change. Test in Task 3.
2. Existing admin channel `SpeedRunner`, player types `speedrunner` → attaches that channel, no duplicate / unique violation. Test in Task 2.
3. Player renames to a login that already belongs to another channel (owned or not) → `Conflict`, their current channel untouched, no unique violation. Test in Task 2.
4. Input variants `https://www.twitch.tv/Foo_Bar/`, `twitch.tv/foo_bar`, `@foo_bar`, `  foo_bar ` → `foo_bar`; `ab`, `foo bar`, `https://youtube.com/x` → invalid. Test in Task 1.
5. Deactivated channel: player clears the field then re-enters the same login → channel re-attached and reactivated (owner decision, 2026-12-22). Test in Task 2.

---

### Task 1: Login normalizer

**Files:**
- Create: `src/BoundedContext/Twitch/Domain/Service/TwitchLoginNormalizer.php`
- Test: `tests/BoundedContext/Twitch/Unit/Domain/Service/TwitchLoginNormalizerTest.php`

**Interfaces:**
- Produces: `TwitchLoginNormalizer::normalize(?string $input): ?string` (static, pure) — returns the lowercase login, or `null` when the input is empty or invalid.

- [ ] **Step 1: Write the failing test** — `#[DataProvider]` `testNormalize(?string $input, ?string $expected)` with:
  `'foo_bar'→'foo_bar'`, `'  Foo_Bar '→'foo_bar'`, `'@foo_bar'→'foo_bar'`, `'twitch.tv/foo_bar'→'foo_bar'`, `'https://www.twitch.tv/Foo_Bar/'→'foo_bar'`, `'http://twitch.tv/foo_bar?ref=x'→'foo_bar'`, `null→null`, `''→null`, `'ab'→null` (too short), `str_repeat('a', 26)→null`, `'foo bar'→null`, `'https://youtube.com/foo_bar'→null`.
- [ ] **Step 2: Run** `php bin/phpunit tests/BoundedContext/Twitch/Unit/Domain/Service/TwitchLoginNormalizerTest.php` — FAIL (class not found).
- [ ] **Step 3: Implement** — trim, strip leading `@`, strip optional `http(s)://`, `www.`, `twitch.tv/` prefix and anything after `/`, `?` or `#`; lowercase; return it only if it matches `/^[a-z0-9_]{4,25}$/`. Any other host (contains `.` or `/` after stripping) → `null`.
- [ ] **Step 4: Run** the same command — PASS.
- [ ] **Step 5: Commit** `feat(twitch): normalize the Twitch login typed by a player`.

### Task 2: Channel model + migration + ChannelLinker

**Files:**
- Modify: `src/BoundedContext/Twitch/Domain/Entity/Channel.php`
- Modify: `src/BoundedContext/Twitch/Infrastructure/Doctrine/Repository/ChannelRepository.php`
- Create: `src/BoundedContext/Twitch/Domain/ValueObject/ChannelLinkOutcome.php`
- Create: `src/BoundedContext/Twitch/Application/Service/ChannelLinker.php`
- Create: `migrations/VersionYYYYMMDDHHMMSS.php` (generated)
- Test: `tests/BoundedContext/Twitch/Integration/Application/ChannelLinkerTest.php`

**Interfaces:**
- Consumes: `TwitchLoginNormalizer::normalize()`.
- Produces:
  - `Channel::getPlayer(): ?Player`, `setPlayer(?Player): static`, `isActive(): bool`, `setIsActive(bool): static` (column `is_active`, default `true`). Mapping: `#[ORM\OneToOne(targetEntity: Player::class)] #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]`, no inverse side on `Player`.
  - `ChannelRepository::findOneByLogin(string $login): ?Channel` (compares `LOWER(username)`), `findOneByPlayer(Player $player): ?Channel`, `findActive(): list<Channel>`.
  - `enum ChannelLinkOutcome: string { Unchanged, Created, Attached, Renamed, Detached, Conflict, Invalid }`.
  - `ChannelLinker::link(Player $player): ChannelLinkOutcome` — persists but **never flushes**.

Rules of `link()` (from the spec), with `$login = normalize($player->getTwitch())` and `$current = findOneByPlayer($player)`:
  - raw value non-empty but `$login === null` → detach `$current` if any (player `null`, `isActive=false`), return `Invalid`.
  - `$login === null` → detach `$current` if any → `Detached`, else `Unchanged`.
  - `$current` and its lowercased username equals `$login` → `Unchanged`.
  - `$other = findOneByLogin($login)` belongs to another player → `Conflict` (nothing touched).
  - `$current` exists: if `$other` exists (unowned) → `Conflict`; else `username = $login` → `Renamed`.
  - no `$current`: `$other` unowned → attach (status untouched) → `Attached`; else create `name = username = $login`, active, not community → `Created`.

- [ ] **Step 1: Write the failing tests** in `ChannelLinkerTest` (KernelTestCase, `use Factories`, unique suffix per test like `StreamSynchronizerTest`, flush after `link()` in the helper):
  - `testCreatesAChannelForANewLogin` → `Created`, channel username = login, player set, `isActive()` true, `isCommunity()` false.
  - `testAttachesAnUnownedChannelIgnoringCase` (admin channel `SpeedRunner<suffix>`, player types lowercase) → `Attached`, same channel id, still one channel for that login.
  - `testKeepsAChannelOwnedByAnotherPlayer` → `Conflict`, channel still owned by the first player.
  - `testRenamesTheLinkedChannel` → `Renamed`, same id, new username.
  - `testRenameToATakenLoginIsAConflict` → `Conflict`, current channel username unchanged.
  - `testClearingDetachesAndDeactivates` → `Detached`, channel player `null`, `isActive()` false.
  - `testInvalidValueDetaches` (`'foo bar'`) → `Invalid`, channel detached and inactive.
  - `testReenteringTheLoginReactivatesTheChannel` (clear, re-enter) → `Attached`, same channel, `isActive()` true.
  - `testSameLoginIsUnchanged` → `Unchanged`.
- [ ] **Step 2: Run** `php bin/phpunit tests/BoundedContext/Twitch/Integration/Application/ChannelLinkerTest.php` — FAIL.
- [ ] **Step 3: Add the Channel fields and repository methods**, then `php bin/console doctrine:migrations:diff`; review the generated migration (only `pnt_channel` changes: `player_id` nullable unique FK `ON DELETE SET NULL`, `is_active TINYINT(1) DEFAULT 1 NOT NULL`); drop anything unrelated it picked up.
- [ ] **Step 4: Implement `ChannelLinkOutcome` and `ChannelLinker`.**
- [ ] **Step 5: Run** `make db-test` then the test command — PASS.
- [ ] **Step 6: Commit** `feat(twitch): link a channel to a player`.

### Task 3: Player listener

**Files:**
- Create: `src/BoundedContext/Twitch/Infrastructure/Doctrine/EventListener/LinkPlayerChannelListener.php`
- Test: `tests/BoundedContext/Twitch/Integration/Infrastructure/LinkPlayerChannelListenerTest.php`

**Interfaces:**
- Consumes: `ChannelLinker::link()`.
- Produces: nothing used by later tasks.

Mechanics (decided): `#[AsEntityListener]` on `Player` for `postPersist` and `postUpdate`; on `postUpdate` keep the player only if `$uow->getEntityChangeSet($player)` has `twitch`; on `postPersist` keep it if `getTwitch()` is non-empty. `#[AsDoctrineListener(Events::postFlush)]` on the same class: if the queue is non-empty, take it, empty it, `link()` each player, then `flush()` once (queue emptied first, so the nested flush does not loop).

- [ ] **Step 1: Write the failing tests:**
  - `testCreatingAPlayerWithATwitchLoginCreatesTheChannel` (`PlayerFactory::createOne(['twitch' => 'https://twitch.tv/Login<suffix>'])`) → a `Channel` with username `login<suffix>` linked to the player.
  - `testChangingTheTwitchFieldRenamesTheChannel` → same channel id, new username.
  - `testUpdatingAnotherFieldDoesNotTouchTheChannel` (admin deactivated it, then player `pseudo` changes) → channel still inactive, same username, still linked, and no other channel exists for that player.
- [ ] **Step 2: Run** `php bin/phpunit tests/BoundedContext/Twitch/Integration/Infrastructure/LinkPlayerChannelListenerTest.php` — FAIL.
- [ ] **Step 3: Implement the listener.**
- [ ] **Step 4: Run** the test command — PASS; also run `php bin/phpunit tests/BoundedContext/VideoGamesRecords/Core` to check Player flows still pass.
- [ ] **Step 5: Commit** `feat(twitch): keep a player's channel in sync with their profile`.

### Task 4: Sync active channels only + admin

**Files:**
- Modify: `src/BoundedContext/Twitch/Application/Service/StreamSynchronizer.php` (use `findActive()` instead of `findAll()`)
- Modify: `src/BoundedContext/Twitch/Presentation/Admin/ChannelAdmin.php`
- Modify: `src/BoundedContext/Twitch/Presentation/Resources/translations/TwitchAdmin.en.yml`, `TwitchAdmin.fr.yml`
- Test: `tests/BoundedContext/Twitch/Integration/Application/StreamSynchronizerTest.php`, `tests/BoundedContext/Twitch/Functional/Presentation/PartnerAndTwitchAdminTest.php`

**Interfaces:**
- Consumes: `Channel::isActive()`, `ChannelRepository::findActive()`.

- [ ] **Step 1: Write the failing test** `testIgnoresInactiveChannels` in `StreamSynchronizerTest`: inactive channel live on Twitch → result `skipped: 1, created: 0` and no stream recorded (the mocked API still returns it, so it lands as an unknown channel).
- [ ] **Step 2: Run** `php bin/phpunit tests/BoundedContext/Twitch/Integration/Application/StreamSynchronizerTest.php` — FAIL.
- [ ] **Step 3: Switch `StreamSynchronizer` to `findActive()`.** Run — PASS.
- [ ] **Step 4: Admin** — form: `player` as `ModelAutocompleteType` (`property: 'pseudo'`, `required: false`) and `isActive` checkbox; list: `player`, `isActive` (`editable: true`); filters: `player`, `isActive`; show: `player`, `isActive`. Labels `channel.{form,list,filter,show}.{player,is_active}`: en `Player` / `Active`, fr `Joueur` / `Active`. Check `PlayerAdmin` exposes an autocomplete-capable `pseudo` field; if not, use `ModelListType`.
- [ ] **Step 5: Run** `php bin/phpunit tests/BoundedContext/Twitch/Functional` — PASS (the untranslated-label regex covers the new keys).
- [ ] **Step 6: Commit** `feat(twitch): only follow active channels and manage owner and status in admin`.

### Task 5: Backfill command

**Files:**
- Create: `src/BoundedContext/Twitch/Application/Command/LinkPlayerChannelsCommand.php` (`vgr:twitch:link-player-channels`)
- Test: `tests/BoundedContext/Twitch/Integration/Application/LinkPlayerChannelsCommandTest.php`

**Interfaces:**
- Consumes: `ChannelLinker::link()`, `ChannelLinkOutcome`.

Behavior: iterate players with non-empty `twitch` (`PlayerRepository` query, batches of 100 with `flush()` + `clear()`), `link()` each, print a count per outcome, then a table of `Conflict` and `Invalid` rows (player id, pseudo, raw value). Idempotent: a second run reports only `Unchanged` (plus the same conflicts/invalids). The listener must not double-process: the command calls `link()` directly and the listener only reacts to `twitch` changes, which the command does not make.

- [ ] **Step 1: Write the failing test** with `CommandTester`: three players (`valid`, `'foo bar'`, two players sharing one login) → output contains `Created`, `Invalid`, `Conflict` counts and the invalid/conflicting pseudos; second run → `Created: 0`.
- [ ] **Step 2: Run** `php bin/phpunit tests/BoundedContext/Twitch/Integration/Application/LinkPlayerChannelsCommandTest.php` — FAIL.
- [ ] **Step 3: Implement the command.**
- [ ] **Step 4: Run** — PASS.
- [ ] **Step 5: Commit** `feat(twitch): add a command linking existing player channels`.

### Task 6: Final checks

- [ ] `make db-test` — migrations and mapping in sync.
- [ ] `php bin/phpunit tests/BoundedContext/Twitch` — all PASS.
- [ ] `make qa` — no errors.
- [ ] Deploy note for the user: after `doctrine:migrations:migrate`, run `php bin/console vgr:twitch:link-player-channels` once on prod and review the conflicts/invalid list.
