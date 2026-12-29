---
name: workspace-stale-token-renewal
description: A Workspace or panel request refused for a stale form token renews it (api.php session_token) and is sent once more; an ended sign-in keeps the typed message (#11318, #17615)
---

## Why did a page left open overnight answer "Your session expired"?
- The server drops an idle PHP session; the next request is signed in again by the remember-me cookie, and `pg_session_sign_in()` renews the form token. The page still sends the token it was drawn with, so `validate_token()` refuses although the person is signed in. Reloading fixed it (#11318, seen on a phone).

## What happens now?
- `validate_token()` in `api.php` answers that refusal with `code: 'token'`, apart from an ended sign-in (`code: 'session'`, `panel_login_refusal()`).
- The page has one renewal, `window.pgPanelToken` (made in `assets/js/backend.src.js` from `keeper()` of `assets/js/pg_token_retry.js`, first in `backend.min.js`): on `code: 'token'` it asks `session_token` for the session's token, hands it to every holder (`hold(put)`: the `software_token` global, the Workspace's `CFG.token`) and sends the request once more. Requests refused together share one renewal. A second token refusal, or a renewal without a token, is shown as the first refusal.
- `send(request)` is for a request that rejects when refused (`api()` in `assets/js/workspace.js`), `ask(request)` for one that resolves to the server's answer as it came (the menu's lists, `pg_token_ajax()`).
- The panel's own callers (the bell, the menu's lists) and those not covered: `ui/panel-stale-token-callers.md`.
- So sending, reactions, tasks and notes all renew silently: they all go through `api()`.
- The `ws_calc` reads of `workspace_editor.js` (`calcAsk()`) and a mail's `formPost()` (`workspace_mail.js`) renew too.
- Not covered: `apiUpload()` (a file post); it works again once any request of the page has renewed the token.

## What is the session_token action?
- A row in `pg_panel_actions()` (`includes/panel/dashboard.php`, `pg_panel_session_token()`): `any_role`, so the general gate refuses a request without a signed-in session with `code: 'session'`; it reads, needs no token, and refuses a request that signed in with a password (no page token to renew). It answers `data.token`.
- Safe to hand out: api.php never sends `Access-Control-Allow-Credentials`, so another site cannot read a credentialed answer; the same token is printed on every page the person opens.
- A panel page's requests go out only as the person it was drawn for: the shared senders name that person (`page_person`, from `software_user`) and api.php compares it once, before any action (`pg_panel_other_person_refusal()`: `code: 'session'`, `other: true`). Only compared, never read as who acts; a request that names nobody passes (#22872).

## What does the person see when the sign-in really ended?
- The composer's `sendFailed()` (send, edit, scheduled edit): the box is emptied only after the server took the message, so the text stays; the draft is written at once, and the notice says "You are signed out, so the message was not sent. What you wrote stays in the box: sign in again, then send it."
- Tests: `tests/workspace_token_retry_test.php` (the rule in Node, the server side in source), `tests/panel_token_retry_test.php` (the page's one renewal, the panel's callers).
