---
name: data-site-script
description: pg_data.js (#15998), a site page's script for data_rows.php: PGData.table(id) and its calls, the token kept and started again, an add's key and its one resend, how refusals reach the page
---

## What is it?
- `assets/js/pg_data.js`, of the Pinegrap Artifacts family (`core/artifacts-family-licence.md`, listed in `license-editors.txt`). Plain ES5 with `fetch` and Promises, no jQuery, no bundle: a page that wants it loads it with its own `<script src="{path}pinegrap/assets/js/pg_data.js">`; no site page loads it by default.
- No form or widget of the product uses it: a visitor adds, changes or removes a row only on a page a developer writes; the Data widget only shows. A sandboxed tool reaches the endpoint through its own page's relay, a site's content not in this repository (`workflow/decisions-made-product-220.md`).
- `window.PGData.table(id, {endpoint?})` answers one object a table and endpoint, so a page's parts share its token. Calls, each a Promise: `start()` -> `{may, columns, captcha}`; `captcha(el)` (`data-site-captcha.md`); `list(query)` and `mine(query)` -> `{rows, next}`; `add(cells, {captcha?, key?})` -> `{id, revision, repeat?}`, `update(id, revision, cells)` -> `{id, revision}`; `remove(id, revision?)` -> `{id}` (the endpoint's `delete`).
- The endpoint is `data_rows.php` beside the `assets/js/` folder the script was loaded from (`document.currentScript`), or `options.endpoint`.

## How is the token kept?
- `start` once; kept until a minute before it runs out, its life (`expires_at` less the issue time inside the token) counted from the answer's arrival, so a visitor's wrong clock does not matter.
- An add answered `spent: true` (it set an `elapsed` value, which used its token up) drops the token, unless a restart meanwhile replaced it: the next `start()` asks a new one, so a game's next score counts its seconds from that start. Before the bug hunt (2026-12-17) game 2 of a score table stored 0 seconds (`data-site-script-hunt.md`). `start(true)` asks a new token at once, for a page that times a game from its first move.
- Any call refused with `token` (it ran out, signed in or out; another member: `core/visitor-page-person.md`) calls `start` again and is sent once more; a second `token` refusal reaches the page. Never a loop.
- An `add` that sets `elapsed` after such a restart counts the seconds from the new token: the page cannot carry the old issue time over.

## How do refusals reach the page?
- Rejected as `{code, message, status, column?, revision?, retryAfter?}`, the code and the message as data_rows.php answered them, already in the site's language: the script has no text of its own and writes nothing into the page.
- An answer that is not JSON is `failed`, no answer at all `network`, both with an empty message; the page says what it wants.
- Every add carries a key; on `network` it is sent once more after 1.5 s under it, and the server answers a known key with the first row and `repeat: true` for 2 h (a token's life). A second `network` carries `key`: `add(cells, {key})` resends the same add. Update and delete are never resent (`data-site-add-key.md`).
- Bodies carry only what the endpoint reads: `queryBody()` keeps `where`, `join`, `sort`, `dir`, `from`; `cellsBody()` keeps keys that are column ids. What is open or written is still the server's rules alone.

## Where is it tested?
- `tests/data_rows_script_test.php`, in Node with a stub `fetch` (`PGData.parts`): the endpoint beside the script, the renewal time, refusals, the bodies, start once then writes with the token, one restart on `token`, other refusals not sent again.
- Screen check (#15998, sandbox): a page using it on a table opened view and add to everyone, update and delete to members. Signed out: start, list, add. Signed in on another tab: the old token refused, start again, add. Reloaded: mine, an update refused `invalid` with its column, an update, a remove.

Related: docs/memory/workspace/data-site-rows.md, docs/memory/workspace/data-site-writes.md, docs/memory/workspace/data-site-overview.md
