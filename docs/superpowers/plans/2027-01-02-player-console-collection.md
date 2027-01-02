# Player Console Collection Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a player manage an ordered list of the consoles they own (optional comment and photo) and show it on their public profile.

**Architecture:** A new `PlayerConsole` entity in the Core context. `PlayerConsoleManager` holds every write rule (positions, photo lifecycle); one web controller handles the "My consoles" page and a profile controller renders the public tab. Photos go through the shared `PictureUploadManager`.

**Tech Stack:** Symfony 8.2, Doctrine ORM + migrations, Flysystem, Intervention Image 3, Twig/Bootstrap 5, Stimulus + SortableJS (npm, Webpack Encore), PHPUnit + Foundry + DAMA.

**Spec:** `docs/superpowers/specs/2026-12-31-player-console-collection-design.md`

## Global Constraints

- Core = `src/BoundedContext/VideoGamesRecords/Core`, CoreTests = `tests/BoundedContext/VideoGamesRecords/Core`.
- Table `vgr_player_console`, unique on (`player_id`, `platform_id`); one migration for the whole feature.
- `comment`: 255 characters max, optional, plain text, escaped on display (never `|raw`).
- Photo: JPG or PNG, 5 MB max, no GIF; stored on `picture.storage` under `player-console/{playerId}`.
- No status, validation, notification, or link with scores or proofs. `vgr_player_platform` is not touched.
- Web routes carry the `/{_locale}` class prefix; Bootstrap classes only, no inline CSS or `<style>`.
- Front translations (`VgrCore.*.yml`, `SharedKernel.*.yml`) in all 8 locales: en, fr, de, es, it, ja, pt_BR, zh_CN.
- Tests use `Factories`, never `ResetDatabase`.
- Work on `dev`. Commit messages in English; ask before each git command that changes state; never commit `.claude/feature-status/`.

## Review Focus

1. Double click on "Add" (the same platform inserted twice) → no 500, one row, no orphan photo. Tests in Tasks 3 and 4.
2. A file that claims to be an image but is truncated → form error, nothing saved. Test in Task 4.
3. A small file with huge dimensions (e.g. a 20000×20000 PNG) → rejected before GD decodes it. Test in Task 4.
4. Order sent from a stale tab (a console was added or removed elsewhere) → 400, order unchanged, and the page restores the previous order. Tests in Tasks 3 and 4, browser check in Task 5.
5. Comment containing `<script>` → displayed as text on the public profile. Test in Task 6.

---

### Task 1: Entity, repository and migration

**Files:**
- Create: `Core/Domain/Entity/PlayerConsole.php`
- Create: `Core/Infrastructure/Doctrine/Repository/PlayerConsoleRepository.php` (extends `DefaultRepository`)
- Modify: `Core/Infrastructure/Doctrine/Repository/PlatformRepository.php`
- Create: `migrations/Version<timestamp>.php` (generated)
- Create: `CoreTests/Factory/PlayerConsoleFactory.php` (defaults: new player, active platform, position 1, no comment, no picture)
- Test: `CoreTests/Integration/Infrastructure/Doctrine/Repository/PlayerConsoleRepositoryTest.php`

**Interfaces — Produces:**
- `PlayerConsole`: `getId(): ?int`, and getters/setters for `Player $player`, `Platform $platform`, `int $position`, `?string $comment`, `?string $picture`; `TimestampableEntity` trait, as in `LostPosition`.
- `PlayerConsoleRepository::findByPlayer(Player $player): list<PlayerConsole>`, ordered by position then id, platform join-fetched.
- `PlayerConsoleRepository::findOneForPlayer(int $id, Player $player): ?PlayerConsole`
- `PlatformRepository::createAvailableForPlayerQueryBuilder(Player $player): QueryBuilder`, root alias `p`: status `ACTIF`, not already in the player's collection, ordered by name.

- [ ] **Step 1: Write the failing tests**
  - `testFindByPlayerIsOrderedByPosition`: consoles created at positions 2, 1, 3 come back as 1, 2, 3; another player's console is absent.
  - `testFindOneForPlayerIgnoresAnotherPlayersConsole`: returns `null` for another player, the console for its owner.
  - `testAvailablePlatformsExcludeInactiveAndOwned`: with one owned active, one free active and one inactive platform, the result contains the free one and neither of the others (assert on ids; fixtures add other platforms).
- [ ] **Step 2:** Run `php bin/phpunit --filter PlayerConsoleRepositoryTest`. Expected: FAIL, class `PlayerConsole` not found.
- [ ] **Step 3: Implement the entity and repositories.** `player_id`: `nullable: false, onDelete: 'CASCADE'`. `platform_id`: `nullable: false`, no cascade. `Assert\Length(max: 255)` on `comment`.
- [ ] **Step 4:** Run `php bin/console doctrine:migrations:diff` and review the file: only `vgr_player_console` is created, both foreign keys and the unique index are present, charset matches the other tables. Set the description to `Add the player console collection`.
- [ ] **Step 5:** Run `make db-test`, then the Step 2 command. Expected: schema in sync, 3 tests PASS.
- [ ] **Step 6: Commit** `feat(core): add the player console entity`

---

### Task 2: Unique file names and deletion in PictureUploadManager

**Files:**
- Modify: `src/SharedKernel/Infrastructure/FileSystem/Manager/PictureUploadManager.php`
- Modify: `config/packages/flysystem.yaml`
- Modify: `src/SharedKernel/Presentation/Twig/Extension/StoragePictureExtension.php`
- Test: `tests/SharedKernel/Unit/Infrastructure/FileSystem/Manager/PictureUploadManagerTest.php`

**Interfaces — Produces:**
- `upload(UploadedFile $file, string $directory, ?string $basename = null): string`: `$basename` has no extension and replaces the original name; `null` keeps today's behaviour for the admin uploads.
- `delete(string $directory, string $filename): void`: a missing file is not an error.
- Twig `player_console_picture_url(int $playerId, string $picture): string` → `{storagePublicUrl}/player-console/{playerId}/{picture}`

- [ ] **Step 1: Write the failing tests**, on a `Filesystem` with a `LocalFilesystemAdapter` in a temporary folder removed in `tearDown`
  - `testUploadKeepsTheOriginalNameByDefault`: `my photo.png` → `my-photo.png`.
  - `testUploadUsesTheGivenBasename`: basename `abc123` with a JPEG → `abc123.jpg`, and the file exists.
  - `testUploadStripsExifMetadata`: a GD-made JPEG with an APP1 `Exif\0\0` segment inserted after the SOI marker → the stored content does not contain `Exif`.
  - `testDeleteRemovesTheFile` and `testDeleteIgnoresAMissingFile`.
- [ ] **Step 2:** Run `php bin/phpunit --filter PictureUploadManagerTest`. Expected: the basename and delete tests FAIL.
- [ ] **Step 3: Implement** the two methods and the Twig function.
- [ ] **Step 4: Isolate test uploads.** In `flysystem.yaml`, add a `when@test` block that points `picture.storage` to `%kernel.project_dir%/var/storage/test-picture`. Without it, the functional tests would write to the real `../picture` folder.
- [ ] **Step 5:** Run the Step 2 command, then `php bin/console debug:config flysystem --env=test`. Expected: PASS, and the test directory is shown.
- [ ] **Step 6: Commit** `feat(shared): support custom names and deletion in PictureUploadManager`

---

### Task 3: PlayerConsoleManager

**Files:**
- Create: `Core/Application/Manager/PlayerConsoleManager.php`
- Test: `CoreTests/Integration/Application/Manager/PlayerConsoleManagerTest.php`

**Interfaces**
- Consumes: Tasks 1 and 2.
- Produces:
  - `add(PlayerConsole $console, ?UploadedFile $picture): void` (player and platform already set)
  - `update(PlayerConsole $console, ?UploadedFile $picture, bool $removePicture): void`
  - `remove(PlayerConsole $console): void`
  - `reorder(Player $player, array $ids): void` (`list<int>`), throws `\InvalidArgumentException`

**Rules**
- `add` puts the console last (highest position + 1).
- Photo basename: `bin2hex(random_bytes(16))`.
- Write order: upload the new file, flush, then delete the old file. If the flush fails, delete the new file and rethrow.
- A new photo wins over `$removePicture`.
- A `FilesystemException` while deleting an old file is logged, not thrown: the database is already correct.
- `remove` renumbers the remaining consoles 1..n in the same flush.
- `reorder` requires exactly the player's ids, each once; otherwise it throws before any change.

- [ ] **Step 1: Write the failing tests**
  - `testAddAppendsAtTheEnd`: two adds → positions 1 and 2.
  - `testAddStoresThePictureUnderAGeneratedName`: `picture` matches `/^[0-9a-f]{32}\.png$/` and the file exists in `player-console/{playerId}`.
  - `testAddTwiceTheSamePlatformLeavesNoOrphanFile`: the second add throws `UniqueConstraintViolationException`; the folder still holds one file.
  - `testUpdateReplacesThePicture`: the new file exists, the old one is gone.
  - `testUpdateRemovesThePicture`: `picture` is `null`, the file is gone.
  - `testRemoveDeletesThePictureAndRenumbers`: removing 2 of 3 → positions 1 and 2, file gone.
  - `testReorder`: ids `[c, a, b]` → positions 1, 2, 3 in that order.
  - `testReorderRejectsAnInvalidList` with a data provider: missing id, duplicated id, another player's id → exception, positions unchanged.
- [ ] **Step 2:** Run `php bin/phpunit --filter PlayerConsoleManagerTest`. Expected: FAIL, class not found.
- [ ] **Step 3: Implement** the manager from the rules above.
- [ ] **Step 4:** Run the Step 2 command. Expected: PASS.
- [ ] **Step 5: Commit** `feat(core): add the player console manager`

---

### Task 4: "My consoles" page

**Files:**
- Create: `Core/Presentation/Form/PlayerConsoleType.php`
- Create: `Core/Presentation/Web/Controller/Player/ConsoleController.php`
- Create: `Core/Presentation/Resources/views/player/consoles/index.html.twig`, `edit.html.twig`
- Modify: `src/SharedKernel/Presentation/Resources/views/base.html.twig:339` and `components/_mobile_menu_offcanvas.html.twig:140` (link after "Friends")
- Modify: the 8 `VgrCore.*.yml` and the 8 `SharedKernel.*.yml`
- Test: `CoreTests/Functional/Web/PlayerConsoleTest.php`

**Interfaces**
- Consumes: Tasks 1 to 3.
- Produces these routes, all `ROLE_USER`:

| Route | Path | Methods |
|---|---|---|
| `vgr_my_consoles` | `/my-consoles` | GET, POST (add form) |
| `vgr_my_consoles_edit` | `/my-consoles/{id}/edit` | GET, POST |
| `vgr_my_consoles_remove` | `/my-consoles/{id}/remove` | POST, token `remove-console-{id}` in `_token` |
| `vgr_my_consoles_reorder` | `/my-consoles/reorder` | POST, JSON `{"ids": [3, 1, 2]}`, token `reorder-consoles` in the `X-CSRF-Token` header |

- Reorder answers 204, 400 (invalid list or JSON) or 403 (token).
- Markup used by Task 5: each card has `data-console-id`, with a `.console-handle` grip icon.

**Form `PlayerConsoleType`** (`data_class: PlayerConsole`)
- Option `player` (`?Player`, default `null`). When set, add a `platform` `EntityType` fed by `createAvailableForPlayerQueryBuilder`; when `null` (edit), there is no platform field.
- `comment`: `TextType`, not required.
- `picture`: `FileType`, unmapped, not required, `Assert\Image` with `maxSize: PictureUploadManager::MAX_FILE_SIZE`, `mimeTypes: ['image/jpeg', 'image/png']`, `maxPixels: 25_000_000`. Help text `console.form.picture.help`.
- `removePicture`: unmapped checkbox, only when the console already has a photo.

**Controller rules**
- Player found with `PlayerRepository::getPlayerFromUser`; `null` → access denied, as in `FriendController`.
- Console found with `findOneForPlayer`; `null` → 404, so another player's console is never revealed.
- Intervention `DecoderException` → form error `console.error.picture_invalid`, status 422.
- `UniqueConstraintViolationException` on add → warning flash `console.error.already_added`, then redirect.
- Success → flash and redirect to `vgr_my_consoles`.

**Translation keys** (English copy; translate into the other 7 locales)

```yaml
# VgrCore
console:
  title: My consoles
  empty: You have not added any console yet.
  drag_hint: Drag the consoles to sort them, your favorite first.
  form:
    platform: {label: Console, placeholder: Choose a console}
    comment: {label: Comment}
    picture:
      label: Photo
      help: "JPG or PNG, 5 MB max. The photo is public. We recommend placing a note with your username next to the console."
    remove_picture: Delete the photo
  action: {add: Add, edit: Edit, save: Save, remove: Remove, remove_confirm: Remove this console?}
  flash: {added: Console added., updated: Console updated., removed: Console removed.}
  error:
    already_added: This console is already in your collection.
    picture_invalid: This image cannot be read.
    picture_type: Only JPG and PNG images are accepted.
    picture_size: The photo must not exceed 5 MB.
    picture_dimensions: The dimensions of this image are too large.
    reorder: The order could not be saved. Reload the page and try again.
# SharedKernel
navigation.user_menu.consoles: My consoles   # nested under the existing navigation.user_menu
```

- [ ] **Step 1: Write the failing tests**, with `loginUser($this->getPlayerUser(), 'user')` and tokens read from the rendered page
  - `testAnonymousIsRedirectedToLogin`
  - `testAddConsoleWithCommentAndPicture`: redirect, then the page shows the platform name and the comment.
  - `testOwnedPlatformIsNotOffered`: the option is absent; posting its id anyway → 422, still one row.
  - `testInvalidPictureIsRejected` with a data provider: GIF, text file renamed `.png`, truncated PNG, PNG whose header declares 20000×20000, file over 5 MB → 422, no row created.
  - `testEditChangesCommentAndRemovesPicture`
  - `testRemoveConsole`, and `testRemoveWithBadTokenDoesNothing`
  - `testReorder` → 204 and new order; `testReorderWithIncompleteList` → 400; `testReorderWithBadToken` → 403.
  - `testAnotherPlayersConsoleIsNotAccessible`: edit and remove → 404.
- [ ] **Step 2:** Run `php bin/phpunit --filter PlayerConsoleTest`. Expected: FAIL, 404 on `/en/my-consoles`.
- [ ] **Step 3: Implement** the form, controller, templates and menu links. Follow `friends.html.twig` for breadcrumb, header and empty state, without its inline styles.
- [ ] **Step 4:** Add the translations, then check them with the `i18n-sync` skill. Expected: no missing key for `console.*` and `navigation.user_menu.consoles`.
- [ ] **Step 5:** Run the Step 2 command. Expected: PASS.
- [ ] **Step 6: Commit** `feat(core): add the "My consoles" page`

---

### Task 5: Drag-and-drop ordering

**Files:**
- Modify: `package.json`, `package-lock.json` (`npm install sortablejs@^1.15`)
- Create: `assets/controllers/console_sort_controller.js`
- Modify: `Core/Presentation/Resources/views/player/consoles/index.html.twig`

**Interfaces — Consumes:** `vgr_my_consoles_reorder`, `data-console-id` and `.console-handle` from Task 4.

**Behaviour**
- Stimulus values: `url` (String), `token` (String). Targets: `list`, `error` (a hidden `alert alert-danger` with `console.error.reorder`).
- `connect()` creates the `Sortable` with `handle: '.console-handle'`, so the page still scrolls on touch screens; `disconnect()` destroys it, for Turbo navigation.
- `onEnd` posts the ids. Dragging is disabled until the response arrives, so two saves cannot cross.
- On failure, restore the last saved order with `sortable.sort()` and show the error; on success, hide it.

- [ ] **Step 1:** Install the package and write the controller and its markup.
- [ ] **Step 2:** Run `npm run build`. Expected: compiled without error.
- [ ] **Step 3: Check in the browser.** The user logs in; never create an account for this. Move a console and reload → order kept. Delete a console in a second tab, then drag in the first → error shown, previous order restored.
- [ ] **Step 4: Commit** `feat(core): sort consoles by drag and drop`

---

### Task 6: "Consoles" tab on the public profile

**Files:**
- Create: `Core/Presentation/Web/Controller/Player/Profile/Consoles.php` (extends `AbstractProfileController`)
- Create: `Core/Presentation/Resources/views/player/profile/consoles.html.twig`
- Modify: `Core/Presentation/Resources/views/player/profile/_base.html.twig` (tab after "Games", `current_tab == 'consoles'`)
- Modify: the 8 `VgrCore.*.yml`: `player.profile.tabs.consoles` ("Consoles"), `player.profile.consoles.empty` ("This player has not added any console yet.")
- Test: `CoreTests/Functional/Web/PlayerProfileTest.php`

**Interfaces**
- Consumes: `findByPlayer`, `player_console_picture_url`.
- Produces: route `vgr_player_profile_consoles`, `/player/{id}-{slug}/consoles`, GET, public.

**Display:** Bootstrap cards in the player's order with the platform image (`platform.picture ?: asset('img/default/platform.png')`), name, comment, and the photo (`img-fluid`, `loading="lazy"`) linking to the full-size file in a new tab.

- [ ] **Step 1: Write the failing tests**, all as an anonymous visitor
  - `testConsolesTabShowsConsolesInOrder`: the platform names appear in position order, and the photo URL ends with `/player-console/{playerId}/{picture}`.
  - `testConsolesTabKeepsInactivePlatforms`
  - `testConsolesTabEscapesTheComment`: `<script>alert(1)</script>` appears as `&lt;script&gt;`.
  - `testConsolesTabEmpty`: shows the empty message.
- [ ] **Step 2:** Run `php bin/phpunit --filter PlayerProfileTest`. Expected: the 4 new tests FAIL with 404.
- [ ] **Step 3: Implement** the controller, template, tab and translations.
- [ ] **Step 4:** Run the Step 2 command. Expected: PASS.
- [ ] **Step 5: Final checks.** Run `make db-test`, `make qa` and `make test`. Expected: no error, no failure.
- [ ] **Step 6:** Add `PlayerConsole` to the entity list in `Core/CLAUDE.md`.
- [ ] **Step 7: Commit** `feat(core): show the console collection on the player profile`

---

## Deployment notes

- Check that PHP `upload_max_filesize` and `post_max_size`, and the web server body limit, are above 5 MB in production.
- `memory_limit` must allow decoding a 25-megapixel image (about 100 MB for GD alone). If it is 128 MB, lower `maxPixels`.
- Deleting a player removes the rows by cascade but leaves the files in `player-console/{playerId}`, as proofs already do.
