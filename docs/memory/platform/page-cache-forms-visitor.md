---
name: page-cache-forms-visitor
description: Page cache: what on a public page is one visitor's and what becomes of it (kept, fetched, drawn each time), tried on the 2,197 starter addresses; what makes a kept shop page old
---

## What differs between two visitors?
- Tried (2026-12-26): the 2,197 addresses drawn twice, for two visitors without cookies, of another browser, language and referrer, the marked forms blanked: 2,107 came out letter for letter the same. The others differ in the random id of a product gallery (harmless), a topic's or article's view count, and one article's list of most read: figures as old as the copy.

## What becomes of each thing?
- Kept: prices for a signed-out visitor, stock left, reviews and stars, comments, the empty cart link, "Tell me" and "Notify me" forms, a form's steps (their draft is in the browser), hearts (`pg_wishlist.js` fills them), the page of a visitor who answered the cookie notice.
- Kept once a value: country and market prices, device, language path, experiment variant.
- Fetched when the form is touched: the token, `pg_form_issued`, `pg_form_drawing`, the CAPTCHA question.
- Drawn each time, by the session rule: a cart (its count, "in your cart", cross-sells without the cart's products), a chosen currency, an offer code, a refused form with its errors, a notice such as "Stop waiting", a form sent in this visit.
- Drawn each time, since only a signed-in visitor has it: contact-group and account prices, prefilled fields, "you answered already", the pencil of staff.
- Drawn each time, by the address: a field filled from the address, a confirmation, `?cart_added=`.
- There is no poll and no "recently viewed" list in a public page; a quote is asked for in the cart.

## What makes a kept shop page old?
- A price, product, offer or currency saved, a supplier feed, a scheduled offer, a product that sells out or comes back, midnight. The number left waits for the lifetime; the cart asks the stock and the price again.
- A signed-in customer's cart and checkout no longer empty the cache (`page-cache-customer-posts.md`); an event's date that fills or frees a place marks its page (`page-cache-event-address.md`).
- A proxy is reached by no clearing: with one in front, a price may be as old as the lifetime (`page-cache-proxy-rules.md`).

Related: docs/memory/platform/page-cache-forms.md, docs/memory/platform/page-cache-invalidation.md
