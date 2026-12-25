---
name: updated-while-open-hunt
description: Pages, forms and payments open while the software is updated (PR #18216): what the old page, the gap before the upgrade steps and a second updater did, what was fixed, what read clean, what is left
module: maintenance_mode, update, editor
---

## What is the gap?
- The moment between the new files and the finished upgrade steps: `pg_schema_upgrade_pending()` is true, new code reads old tables. Anonymous visitors are served; staff go to the installer (`pg_require_current_schema()`).

## What does a signed-in member see in the gap?
- A 503 notice, "This site is being updated and will be back shortly.", at the address asked for, with Retry-After (`pg_upgrade_member_gate()`, called from `pg_maintenance_gate()`). The session survives. Before, a member was sent to the installer's screen, which asks for an administrator's password.
- A member's cart, checkout or site form sent in the gap is kept, not stored (`update-member-post-kept.md`).

## What happened to a Pay With Iyzico payment started before the update?
- The customer paid and came back, and the order stayed incomplete: the return of a payment started by the old release was not recognised. `includes/payments/iyzico.php` now completes it.

## Why does a settings form carry its release?
- A form opened before an update does not send the settings the update brought, and a missing checkbox reads as "off", so saving switched them off. The form now carries a release field and an older one is refused with a notice (`../ui/settings-pane-stale-page.md`).

## What if two people press Update?
- The second run's `pg_extract_archive()` swept the first one's staging files while it was replacing. Now `pg_extract_archive_lock()` holds a `flock` on `data/temp/update_files.lock`; the second is refused with `$failure['busy']` and a message, and leaves the first run's replacing mark alone. A killed run lets the lock go; between two calls its claim keeps another person out for two minutes (`update-replace-resumable.md`). A server that cannot lock goes on without it.
- Left: the second person's backup step deletes the first one's `update_backup_*` folder; the first run then stops with a message.

## Can a browser keep an old script or style?
- Panel and site assets carry `?v=` from the file's own time. The two that did not, the Bootstrap bundle imported by `assets/js/pg_bs6_bridge.js` and `ckeditor.js`, were kept up to a week. They carry one now; the bridge's is the first 12 characters of the bundle's SHA-256, so a new bundle needs a new value (`tests/library_script_version_test.php` fails until it is changed).

## What read clean (2026.4.10 updated to 2026.11.0, sandbox)?
- Opened before, used after: cart, express order to the receipt (it asks once to review a changed total), sign-in, sign-up, password reset, 16 panel edit forms, a list table's search, a Workspace message, a design saved in the Visual Page Editor.
- In the gap: anonymous cart and order of a product without a form of its own (with one: `update-member-post-kept.md`), sign-up, password reset, the site's files (`get_file.php` falls back without `files.storage`), the API's old routes, MCP `tools/list`, the scheduled jobs' exit code.
- A site form opened before the update is refused once as expired, by design (`../waf/form-submission-checks.md`).

## What was not run?
- A booking and a visitor chat conversation across the update, a job with due work in the gap, a real gateway, and the update through the panel's own buttons with two people.

Related: docs/memory/platform/update-member-post-kept.md, docs/memory/platform/update-replace-window.md, docs/memory/release/upgrade-runner-hunt.md
