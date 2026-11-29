---
name: settings-fediverse
description: Settings › Fediverse: folded rows and lines, handle check, Look me up, what is published, followers, blocks and deliveries as capped lists, the rel=alternate link
module: activitypub_settings, fediverse_settings_fold
---

## Where does it live?
- Category `fediverse` under Running the site (`registry.php`): cards `pgset-fediverse`, `-publish`, `-followers`, `-deliveries` in `includes/settings/fediverse.php`, writes in `fediverse.save.php`, help row `settings_fediverse`. Helpers in `includes/fn/activitypub_settings.php` (`tests/activitypub_settings_test.php`). Before the 2026.11.0 tables one card shows a note and the save writes nothing.

## How is the pane drawn?
- Four folded rows (`ui/settings-fold-rows.md`), keys = card ids without `pgset-`; names, icons, lines and list rows in `includes/fn/fediverse_settings_fold.php`, tested in `tests/settings_fediverse_fold_test.php`. Before the upgrade the note is drawn alone. Built in #12330 (rows) and #12352 (lists), from board A of `settings-last-panes-drawing.md`.
- Lines: account `@handle@host` with pill On, or "Off: the site has no Fediverse address"; published "Records of 2 forms · pages of 1 folder" (a folder not public is not counted) or "Nothing is published yet" (attention while on); "128 followers · 2 blocked" or "No followers yet"; deliveries "3 waiting · 1 could not be delivered" with the rose pill "1 failed" (attention), "Everything was delivered", "Nothing has been sent yet" (`pg_ap_delivery_counts()`).
- Account opened: the switch drawn as the Switch rows pattern (`.pg-set-switch-row`: name and line first, switch at the end, as the Channels pane), group "Profile", Account type a `pg-seg` (radios `ap_type`, ids `ap_type_organization` / `ap_type_person`), "Look me up" quiet at the end.

## What does the save store?
- The `config_text` row `ap_settings` (`platform/activitypub-actor.md`), built by `pg_ap_settings_build()`: `enabled`, `handle`, `type`, `name` (100 characters), `summary` (plain text, 500), `icon` (a public picture's file name, `pg_public_image_choice_ok()`), `publish.forms` / `publish.folders` (only ids the screen offered). Keys it does not draw are kept.
- Cards read `pg_ap_settings_stored()`, not the per-request `pg_ap_settings()`: the pane is drawn again in the save's request.
- Empty `name` / `icon` fall back to the organization name / logo in `pg_ap_site()`.

## Which handles are refused?
- `pg_ap_settings_handle_error()`: empty while the switch is on, anything but `[A-Za-z0-9_]{1,64}`, and a panel user's `user_username` (case and spaces aside): `@<name>@<host>` would read as that person's account. A changed handle with followers warns that they do not move.

## Where are the buttons and lists?
- `ui/settings-fediverse-lists.md`: Look me up, Block, Lift the block, Try again, and the capped lists of followers and deliveries.

## Where do pages carry the account?
- `get_page_content.php` adds `<link rel="alternate" type="application/activity+json" href="<base>@<handle>">` before `</head>` (`pg_ap_alternate_link()`), not in mails; `activitypub.php` is loaded only when an `ap_settings` row exists.

Related: docs/memory/ui/settings-fediverse-lists.md, docs/memory/ui/settings-fold-rows.md, docs/memory/platform/activitypub-actor.md
