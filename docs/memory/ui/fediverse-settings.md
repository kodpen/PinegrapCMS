---
name: fediverse-settings
description: Settings › Fediverse: folded rows and their lines, account card and handle check, Look me up, what is published, followers and blocks, delivery log with Try again, the rel=alternate link
module: activitypub_settings, fediverse_settings_fold
---

## Where does it live?
- Category `fediverse` under Running the site, after Integrations (`registry.php`): cards `pgset-fediverse`, `-publish`, `-followers`, `-deliveries` in `includes/settings/fediverse.php`, writes in `fediverse.save.php`, page path `settings_fediverse.php`, help row `settings_fediverse`. Helpers in `includes/fn/activitypub_settings.php`, pure ones tested in `tests/activitypub_settings_test.php`. Before the 2026.11.0 tables one card shows a note and the save writes nothing.

## How is the pane drawn?
- Four folded rows (`ui/settings-fold-rows.md`), keys = card ids without `pgset-`; names, icons and lines in `includes/fn/fediverse_settings_fold.php`, tested in `tests/settings_fediverse_fold_test.php`. Before the upgrade the note is drawn alone, no row.
- Lines: account `@handle@host` with pill On, or "Off: the site has no Fediverse address"; published "Records of 2 forms · pages of 1 folder" (a chosen folder that is not public is not counted) or "Nothing is published yet" (attention while on); "128 followers · 2 blocked" or "No followers yet"; deliveries "3 waiting · 1 could not be delivered" with the rose pill "1 failed" (attention), "Everything was delivered", "Nothing has been sent yet" (`pg_ap_delivery_counts()`).
- Account opened: `pg-switch` row, group "Profile", Account type a `pg-seg` (radios `ap_type`, ids `ap_type_organization` / `ap_type_person`), "Look me up" quiet at the end. A delivery's pill: Waiting grey, Sent teal, Failed rose (`pg_fediverse_fold_state_pill()`).

## What does the save store?
- The `config_text` row `ap_settings` (`platform/activitypub-actor.md`), built by `pg_ap_settings_build()`: `enabled`, `handle`, `type`, `name` (100 characters), `summary` (plain text, 500), `icon` (a public picture's file name, `pg_public_image_choice_ok()`), `publish.forms` / `publish.folders` (only ids the screen offered; lists declared in the registry). Keys it does not draw are kept from the stored row.
- Cards read `pg_ap_settings_stored()`, not `pg_ap_settings()` (a per-request copy; the pane is drawn again in the save's request).
- Empty `name` / `icon` fall back to the organization name / logo in `pg_ap_site()`.

## Which handles are refused?
- `pg_ap_settings_handle_error()`: empty while the switch is on, anything but `[A-Za-z0-9_]{1,64}`, and a panel user's `user_username` (case and spaces aside): `@<name>@<host>` would read as that person's account. A changed handle with followers warns that they do not move.

## What do the buttons do?
- Named submit buttons (`settings-card-own-button.md`): save first, then the job. `ap_lookup` asks `https://<host>/.well-known/webfinger?resource=acct:<handle>@<host>` (`pg_ap_lookup()`, no `check_address`: it is the site's own configured host) and `pg_ap_lookup_verdict()` says found, unreachable, an HTTP status, not WebFinger, or another actor.
- `ap_block_add` (kind and value, checked by `pg_ap_block_normalize()` before the save writes), `ap_block_remove` = block id, `ap_retry` = delivery id (`pg_ap_delivery_retry()`: only a failed row, back to queued, attempts 0, due now).

## What do the lists show?
- No table: followers, blocks and deliveries are `pg-list-row`s (`pg_fediverse_fold_*_row()`). Followers (newest 200), deliveries (`pg_ap_delivery_log()`, failures first, newest 50) show five, failed first (`pg_fediverse_fold_list_cut()`), then "Show all N" opening `pgset-fediverse-followers-all` / `-deliveries-all`. Lift and Try again carry `form=` for the drawer copies. Blocks: uncapped, pill Account/Server, the block form one line under them.

## Where do pages carry the account?
- `get_page_content.php` adds `<link rel="alternate" type="application/activity+json" href="<base>@<handle>">` before `</head>` (`pg_ap_alternate_link()`), not in mails; `activitypub.php` is loaded only when an `ap_settings` row exists.
