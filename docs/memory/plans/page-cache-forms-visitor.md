---
name: page-cache-forms-visitor
description: Plan page-cache-forms: what in a page with a form belongs to one visitor (kept, fetched or drawn each time), how the gate keeps personal pages out, what makes a kept shop page old
---

## What else differs between two visitors? (tried, 2026-12-26)
- The 2,197 addresses were drawn twice, for two visitors without cookies, of another browser, language and referrer, the marked forms blanked: 2,107 came out letter for letter the same. The others differ in the random id of a product gallery (harmless), a topic's or article's view count, and one article's list of most read. The figures are as old as the copy, as on pages kept today.

## Each thing, and what becomes of it
- Kept: prices for a signed-out visitor, stock left, reviews and stars, comments, the empty cart link, "Tell me" and "Notify me" forms, a form's steps (their draft is in the browser), hearts (`pg_wishlist.js` fills them).
- Kept, from FC11 on: the page of a visitor who answered the cookie notice.
- Kept once a value: country and market prices, device, language path, experiment variant (today's rules).
- Fetched: the token, `pg_form_issued`, `pg_form_drawing`, the CAPTCHA question.
- Drawn each time, by the session rule: a cart (its count, "in your cart", cross-sells without the cart's products), a chosen currency, an offer code, a refused form with its errors, a notice such as "Stop waiting", a form sent in this visit.
- Drawn each time, since only a signed-in visitor has it: contact-group and account prices, prefilled fields, "you answered already", the pencil of staff.
- Drawn each time, by the address: a field filled from the address, a confirmation, `?cart_added=`.
- Not marked, so they stay out: a form with a fee, the staff view of a form, a form for members.
- There is no poll and no "recently viewed" list in a public page; a quote is asked for in the cart.

## How does the gate know a personal page?
- It does not have to: nothing is marked but the forms the steps name. Sign-in, sign-up, My Account, cart and checkout print their token unmarked, so the gate's `token` rule keeps them out as today, beside `personal_checkout`, the folder's access and the session rule. A new form is out until a step marks it.
- A test lists the renderers that may mark a form and fails on another one.

## What must change in the gate?
- `pg_page_cache_personal()` keeps only the first reason, so letting `captcha` go could hide a second one. It has to keep them all.
- A session with fetched questions has `form_captcha` and no `liveforms`; `pg_page_cache_session_captcha_drawn()` calls that personal, and in the trial the next page was drawn. It has to pass.
- Turning the setting must raise the generation: copies made before it were still sent in the trial.

## What makes a kept shop page old?
- Enough as they are: a price, product, offer or currency saved, a supplier feed, a scheduled offer (`offer_prices_look.php`), a product that sells out or comes back, midnight. The number left waits for the lifetime, and the cart asks the stock and the price again.
- Too much today: every POST of a signed-in customer, Add to Cart and each checkout step included, empties the cache for everybody (`pg_page_cache_request_dirties()`). A shop with signed-in buyers would keep nothing for long; FC6 ends it.
- Missing for events: a date that fills or gets a place back marks nothing, and the moments its sale closes and it ends are not named with `pg_page_cache_ends_by()`: FC5.
- A proxy is reached by no clearing: with one in front, a price may be as old as the lifetime. The guide says so.
