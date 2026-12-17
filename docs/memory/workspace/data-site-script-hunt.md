---
name: data-site-script-hunt
description: Bug hunt (2026-12-17) of pg_data.js on a site page against data_rows.php on a sandbox: the scenarios run, what was fixed, what read clean, what was left
---

## How was it run?
- `bash tools/setup_sandbox.sh`; two Data tables opened by SQL (view and add everyone, update and delete members; one with a 40-character check, one score table with `elapsed` fixed and `rows_per_member` 1); two members of role 3; a page at the site root loading `/pinegrap/assets/js/pg_data.js`; three Playwright contexts (signed out, two members).
- The address limits cannot be reached on the sandbox: 127.0.0.1 is not counted (`waf_ip_is_counted()`); a 429 was stubbed with `page.route()`.

## What was fixed?
- Game 2 of a score table stored 0 seconds: the add of game 1 spent the token, `start()` kept it, game 2's add was refused `token` and restarted after the game. Now the add answers `spent: true` and the script drops the token (`data-site-script.md`, `data-site-writes.md`).
- A signed-out visitor refused an update or a delete read "Sign in to see this table." on a page showing the table; a write now reads "Sign in to add or change rows in this table." (`pg_data_rows_sign_in_message()`).

## What read clean?
- Signed out: start, list, add; update, delete and mine refused `sign_in` (a visitor's row is nobody's own, `data-site-access.md`). Signed in: add, mine, an update refused `invalid` with its column, an update, a stale revision refused `changed_meanwhile` with the revision, a remove.
- Between members: mine shows only one's own rows; update and delete of another's row or a visitor's row `not_found`; a token carried to another browser `token`.
- Score table: the second add of a member `limit`; a fixed column sent by the page `invalid` naming it; another member's score cannot be updated; list sorted by score or seconds.
- Network blocked: `network`, nothing written. A forged token restarted once and listed. Page size: 100 rows and `next` 100, then the last 52 and `next` null.

## What was left?
- A lost answer after the row was written reaches the page as `network`; the add sent again writes a second row. An idempotency key would need the endpoint and a store of keys: not done.

Related: docs/memory/workspace/data-site-script.md, docs/memory/workspace/data-site-writes.md, docs/memory/workspace/data-site-rows.md
