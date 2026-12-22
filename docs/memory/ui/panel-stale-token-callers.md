---
name: panel-stale-token-callers
description: Which api.php requests of the panel's scripts renew a stale form token by themselves (pg_token_ajax, window.pgPanelToken) and which do not; how a new request joins (#17615)
---

## Why does a panel request renew its token?
- After an idle session the remember-me cookie signs the person in again and the form token changes; a page left open kept the old one, so the bell and the left menu answered "Your session expired. Reload the page and try again." at every try (#17615). The rule itself: `workspace/workspace-stale-token-renewal.md`.

## How does a new request join?
- jQuery: `pg_token_ajax({ action: '…', … })` (`backend.src.js`), the body without `token`; `.done(response)` gets a refusal as an answer, `.fail(xhr)` a failed request.
- `fetch()`: `window.pgPanelToken.ask(function () { return fetch(…).then(r => r.json()); })`, reading `window.software_token` inside the function: a copy taken outside it sends the stale token again.
- The action must check the token before it does any work, since a refused request is sent again.

## Which requests renew?
- The bell: the list, mark read and unread, remove, Delete All Notifications, a row's Approve, Try again and Mark as done.
- The left menu: the Workspace list with its "Mark all as read" and the talk card's Close, the explorer tree.
- Browser push and the chat's unread count (`pg_push_send()`), the online heartbeat (so an open page renews within 50 seconds of coming back into sight), the health jobs (`data-pg-tool`), Backup Manager's steps.
- The Workspace: everything through its `api()`.

## Which do not?
- In `backend.src.js`, each with its own `fetch()`: the barcode windows, the dashboard's quick contact and quick note, Site Settings' maintenance scan; the sitemap and update checks run seconds after the page is drawn.
- `check_unread_notifications`, `get_widget_data` and `backend_search` check no token.
- The other scripts that read `software_token` (dashboard cards, list tables, the designer) work again once any request above has renewed it, as long as they read the global when they send.
- Forms (`get_token_field()`) keep the token they were drawn with.

Tests: `tests/panel_token_retry_test.php`.
