---
name: panel-open-overnight-hunt
description: Bug hunt of a panel screen left open until its session has ended and gone on with next morning; what lost work, which screens read clean, how it is driven on a sandbox, what is left (#18218)
---

## Which three mornings are there?
- Renewed: the session file is gone, the remember-me cookie signs the person in again, the form token is new, the page holds the old one.
- Signed in again in another tab: the same for the page left open.
- Ended: no cookie; every request is refused with `code: 'session'` until somebody signs in.
- On a sandbox: open the page, delete the session's file (and the cookie for "ended"), then go on typing in the open page.

## What lost work and was fixed?
- Artifact Canvas, chat, translations, order desk, pack, marketplace products, pick waves, event check-in, ERP quick account, tax number query, offer editor, product photos and options, picker upload, Data table cells: a stale token refused every try and the message said to reload. They renew it through `window.pgPanelToken`.
- The counter sale (`add_order.php`): the cart and the customer of an ended session were gone after signing in; `local_sale_resume()` takes the open order of that page back.
- The refusal of an ended sign-in told to reload, which throws the typing away; it now says to sign in in a new tab and try again.

## Why did a script stay refused when the heartbeat renews the token?
- The heartbeat renews `window.software_token` only. A script that copied the token at its start (a config value, a form field, a variable) sent the copy for ever. Read the token when the request is sent.

## What stayed on yesterday?
- Workspace Today and the dashboard: "today" was the day the page was drawn. `siteDay()` in `workspace.js` and `dayNow()` in `pg_dash.js` count from the site's clock and draw the screen again on a new day; a card being typed in is left alone, and a sign-in page as the answer changes nothing. The classic dashboard asks its brief again.

## What read clean?
- Posted forms (the form keeper), a note, a Workspace message, a list's quick edit, the details panel of a list, the bell and the unread counts: nothing typed is lost, no sign-in page is drawn into a screen, a refused poll goes on at its own pace and writes nothing to the log.
- The Page Design Studio by reading only: it reads `software_token` at every send, so a save goes through once the heartbeat has renewed it.

## What is left?
- Files (`view_folders.php`), its file window included: the first save in the first minute is refused with the "reload" text; #18253.
- `place_coordinates.php`, the board and notes imports and passkeys renew nothing; nothing long is typed there.
- `command-palette-records.md` still quotes the old sentence of an ended session.

Related: docs/memory/ui/panel-stale-token-callers.md, docs/memory/ui/panel-unsaved-work-hunt.md, docs/memory/commerce/counter-sale-cart-session.md
