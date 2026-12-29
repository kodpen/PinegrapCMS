---
name: page-cache-forms-hunt
description: Bug hunt of the forms on kept pages (2026-12-28, #22443): dead send button after Back, a button named submit, two sessions on a first visit; what read clean, what is left
module: page_cache_forms
---

## What did the hunt fix?
- A comment form's send button stayed dead: the classic form after Back, and the classic and the designed one after a press without a connection, though the line said to send it again. The forms disabled their button in `onsubmit` / `init_comment_forms()`; `pg_send_once.js` already holds a second press, so nothing disables it now.
- A classic comment form names its button `submit`, so `form.submit = …` threw in `pg_form_values.js` and the rest of the script never ran: after Back the old CAPTCHA question stayed and its right answer was refused.
- On a first visit `page_view.php` and `form_values.php` each started a session. When the first answered last (a slow server, a quick visitor), the message was refused and lost. The values wait for `window.pgPageView`: `page-cache-form-values.md`.

## What read clean?
Tried on seven sandbox sites (the classic sample site, Events, News, Clinic, Online Store, Florist, Online Courses).
- One visitor's data on another's page: every public page kept from a visitor with a campaign, an affiliate code, cookies, another language and a phone, against one kept from a clean visit; a member and a guest on the same pages. The same but for a carousel's random id and a list or date that moves by the clock.
- The first touch on every kept page: token, drawn time, drawing's key and question came for each form, no script error.
- Site forms sent from the copy and from a drawn page, with a file, in steps (the question in a hidden step), a wrong answer, Back and other values, no scripts, a form left open for 20 hours, a translated page.
- Reviews' and products' questions, replies, lessons and event comments; add to cart, reserve, waiting list, back in stock, the classic currency form.
- A form with a fee and a field filled from the address are drawn each time.

## What is left?
- `wishlist.php` on a product page starts a session on a first visit too and is not waited for: it would have to answer after the page view and the values.
- Not tried: a real CDN, Safari and Firefox, a card payment.
- Walked since: A page edited while its form is open: `core/site-walks-left-untried-hunt.md`.

Tests: `comment_form_own_ids_test.php`, `page_cache_forms_script_test.php`, `page_cache_test.php`. Related: docs/memory/platform/page-cache-forms.md, docs/memory/platform/page-cache-hunt.md
