---
name: data-site-script
description: pg_data.js (DT9), a site page's script for data_rows.php: PGData.table(id) and its calls, the token kept and started again, an add's key and its one resend, how refusals reach the page
---

## What is it?
- `assets/js/pg_data.js`, of the Pinegrap Artifacts family (`core/artifacts-family-licence.md`, listed in `license-editors.txt`). Plain ES5 with `fetch` and Promises, no jQuery, no bundle: a page that wants it loads it with its own `<script src="{path}pinegrap/assets/js/pg_data.js">`; no site page loads it by default.
- `window.PGData.table(id, {endpoint?})` answers one object a table and endpoint, so a page's parts share its token. Calls, each a Promise: `start()` -> `{may, columns}`; `list(query)` and `mine(query)` -> `{rows, next}`; `add(cells, {captcha?, key?})` -> `{id, revision, repeat?}`, `update(id, revision, cells)` -> `{id, revision}`; `remove(id, revision?)` -> `{id}` (the endpoint's `delete`).
- The endpoint is `data_rows.php` beside the `assets/js/` folder the script was loaded from (`document.currentScript`), or `options.endpoint`.

## How is the token kept?
- `start` once; kept until a minute before it runs out, its life (`expires_at` less the issue time inside the token) counted from the answer's arrival, so a visitor's wrong clock does not matter.
- An add answered `spent: true` (it set an `elapsed` value, which used its token up) drops the token, unless a restart meanwhile replaced it: the next `start()` asks a new one, so a game's next score counts its seconds from that start. Before the bug hunt (2026-12-17) the spent token was kept: game 2's add was refused `token`, restarted, and stored 0 seconds. `start(true)` asks a new token at once, for a page that times a game from its first move.
- Any call refused with `token` (it ran out, the visitor signed in or out, another session) calls `start` again and is sent once more; a second `token` refusal reaches the page. Never a loop.
- An `add` that sets `elapsed` after such a restart counts the seconds from the new token: the page cannot carry the old issue time over.

## How do refusals reach the page?
- Rejected as `{code, message, status, column?, revision?, retryAfter?}`, the code and the message as data_rows.php answered them, already in the site's language: the script has no text of its own and writes nothing into the page.
- An answer that is not JSON is `failed`, no answer at all `network`, both with an empty message; the page says what it wants.
- Every add carries a key; on `network` it is sent once more after 1.5 s under it, and the server answers a known key with the first row and `repeat: true` for 2 h (a token's life). A second `network` carries `key`: `add(cells, {key})` resends the same add. Update and delete are never resent (`data-site-add-key.md`).
- Bodies carry only what the endpoint reads: `queryBody()` keeps `where`, `join`, `sort`, `dir`, `from`; `cellsBody()` keeps keys that are column ids. What is open or written is still the server's rules alone.

## Where is it tested?
- `tests/data_rows_script_test.php`, in Node with a stub `fetch` (`PGData.parts`): the endpoint beside the script, the renewal time, refusals, the bodies, start once then writes with the token, one restart on `token`, other refusals not sent again.
- Screen check (DT9, sandbox, 2026-12-17): a site page with a table opened view and add to everyone, update and delete to members, a 40-character check on one column and `elapsed` fixed on another.
- Signed out: start, list, add (201, elapsed 2 s). After signing in on another tab: the old token refused, start again, add as the member. Reloaded: mine, an update refused `invalid` with its column, an update (revision 2), a remove. DT7's and DT8's paths worked against a database as written; nothing needed fixing.

Related: docs/memory/workspace/data-site-rows.md, docs/memory/workspace/data-site-writes.md, docs/memory/plans/data-on-site-endpoint.md
