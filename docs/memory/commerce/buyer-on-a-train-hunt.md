---
name: buyer-on-a-train-hunt
description: Bug hunt of a buyer whose connection comes and goes (PR #19458): passkey sign-in, survey score, wishlist heart and cookie answer on a lost line, what was driven clean, what is left
module: passkeys
---

## What was fixed (PR #19458)?
- Passkey sign-in, second step, add a passkey and its e-mailed code: a request without an answer showed the browser's "Failed to fetch". `PgPasskey` rejects with the code `network` and no message; each screen has `texts.network`.
- A survey score chosen in the e-mail was posted once and lost with the line, while the page showed it as chosen. It is sent again: docs/memory/platform/feedback-answer.md.
- A refused wishlist change was only read out to a screen reader, and hearts hidden by a lost first request never came back: docs/memory/commerce/wishlist-heart.md.
- A cookie answer given offline never reached the consent log, because a browser takes a beacon offline and drops it: docs/memory/core/consent-log-cookie-notice.md.

## What rule follows for a page script?
- A rejected `fetch()` carries the browser's English text: map it to a code, never show `error.message` of it.
- `navigator.sendBeacon()` answers true offline: look at `navigator.onLine` when the record must arrive.

## What was driven and found clean?
- Classic shop and Store template: Purchase with a lost answer then Back, open again or reload (one order, its receipt shown); typed words after Back, offline and with an ended session (Chromium keeps them); an offer code whose answer was lost; a product gone and a price changed overnight; contact form sent again; password sign-in and forgotten password with a lost answer.
- A plain add to cart whose answer was lost adds again on the second press: a normal act (docs/memory/platform/visitor-slow-connection-hunt.md).

## What is left?
- `frontend.src.js` shipping methods: a failed request is not repeated for the same address, and an older answer can land last. The walk-in queue page keeps an old place without a word. Issues #19481 and #19482.
- `add_to_cart.src.js` says nothing when its request fails; no page of the code prints it today.
- Not driven: a booking, a form with a photo, a comment, the bank's page, Back after the receipt, quantity answers out of order, a registration whose answer was lost.

## How is it driven?
- Playwright on the sandbox (`tools/setup_sandbox.sh`): `context.setOffline(true)`; for an answer lost after the server did the work, `route.fetch({maxRedirects: 0})` then `route.abort('connectionreset')`.

Related: docs/memory/platform/visitor-slow-connection-hunt.md, docs/memory/core/pressed-twice-hunt.md, docs/memory/ui/one-person-two-tabs-hunt.md
