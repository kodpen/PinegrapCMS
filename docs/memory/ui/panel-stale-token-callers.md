---
name: panel-stale-token-callers
description: Which api.php requests of the panel's scripts renew a stale form token by themselves (pgTokenFetch, pg_token_ajax, window.pgPanelToken) and which do not; how a new request joins (#17615, #17641)
---

## Why does a panel request renew its token?
- After an idle session the remember-me cookie signs the person in again and the form token changes; a page left open kept the old one, so the bell, the barcode windows, the quick note and others answered "Your session expired. Reload the page and try again." at every try (#17615, #17641). The rule itself: `workspace/workspace-stale-token-renewal.md`.

## How does a new request join?
- `fetch()` to api.php: `window.pgTokenFetch({ action: '…', … })` (`backend.src.js`), the body without `token`. It resolves to the server's answer, a refusal included, and rejects when none came or it was not JSON.
- jQuery: `pg_token_ajax({ action: '…', … })`; `.done(response)` gets a refusal as an answer, `.fail(xhr)` a failed request. A second argument is a screen's own endpoint.
- Files or another endpoint: `window.pgPanelToken.ask(function () { form.set('token', window.software_token); return fetch(…).then(r => r.json()); })`. Read the token inside the function: a copy taken outside sends the stale one again.
- The server must refuse the token before any work, since a refused request is sent again, and answer `code: 'token'` (api.php's `validate_token()` does; an own endpoint adds it).
- `tests/panel_token_retry_test.php` fails for a `fetch()` to api.php that carries a token of its own.

## Which requests renew?
- `backend.src.js`: the bell, the left menu's lists, browser push, the heartbeat, the health jobs, Backup Manager; the product's barcode windows, the label designer and a list's barcode print; the header's quick contact and quick note; Site Settings' Maintenance scan; a list's cell edited in place (also `pg_list_table_edit.js`); the e-document and Paraşüt connection tests.
- The stock scans of `barcode_increase_inventory.php` and `barcode_decrease_inventory.php`.
- The shared list's rows, sort and export ticket; the AI writing panel; the designer's start screens, template set-up, code tabs and shared parts of an import; the cloud file picker; offers, audience editor, follow-up, shipping label choice, product code check, feedback, refund preview, Page Layout.
- The Workspace: everything through its `api()`, the calculations of its writing box, sending mail.

## What does the person see when the sign-in ended?
- The server's sentence, where the answer of that window stands; the words in the quick note, the quick contact and the label designer stay. The barcode print of a list closes its empty window and says it in an alert.

## Which do not?
- The sitemap and update checks, seconds after the page is drawn; the script error report.
- `check_unread_notifications`, `get_widget_data` and `backend_search` check no token.
- The other `$.ajax` and `XMLHttpRequest` callers (dashboard cards, the designer, Software Repair) work again once any request above has renewed the token, as long as they read `software_token` when they send.
- Screens with an endpoint of their own whose refusal has no `code: 'token'`: Artifact Canvas, order desk, pack, pick waves, marketplaces, passkeys, board and design imports, Data tables' grid.

## And a posted form (`get_token_field()`)?
- It follows the renewal: `pg_form_keeper.js` puts every renewed token into each hidden `token` field of the page's forms, whichever request renewed it.
- Save of a changed form asks `session_state.php` first and renews the token when the same person signed in again (`form-keeper.md`). The settings dialog does the same through `pgFormKeeper.maySend()`.
- A form posted unchanged, or into another window (`target`), is not asked for: it goes with the token it holds, stale when nothing on the page has renewed it.
