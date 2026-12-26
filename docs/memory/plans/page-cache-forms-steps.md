---
name: page-cache-forms-steps
description: Steps of the plan page-cache-forms (all hold the 2026.11.0 release), claim as [plan:page-cache-forms] FC1: size in product lines, After, files, tests, measurement, what a visitor notices
---

## Which steps are there?
All hold the 2026.11.0 release. FC1 and FC2 stand whole, with what a visitor notices, in `page-cache-forms-cart.md`. Red tests first. Every step but FC1 is off until the setting is on; it is measured with it on, and with it off the figure stays 1,155.

- FC1 (M, ~700) The ground; no form is marked. `form_values.php`, `includes/fn/page_cache_forms.php` (marks, taking the values out, the way without scripts), `assets/js/pg_form_values.js`, the setting, the bucket in `waf.php`, the three changes of the gate.
  - Tests: the marked form blanked and an unmarked token still refused; two reasons kept; the session rule; another site's request, a GET and the 241st call refused; the script under Node (hold, 3 seconds, 10 minutes, Back). Measured: 1,155, setting on and off.

- FC2 (M, ~400) after FC1: Add to Cart. `widgets_catalog.php`, `catalog_detail.php` with the small page, `stock_notify.php`, the currency form.
  - Tests: card, product, variant, gift card, a chosen file; no scripts; a call that fails. Measured: 1,491.

- FC3 (M, ~350) after FC1: the site form: token, drawn time, the drawing's key. `widgets.php`, `custom_form.php`. A page with the built-in question still stays out.
  - Tests: two forms on a page, steps, a file, a fee form unmarked, sent again after Back, a one-field form sent at once, no scripts. Measured with the CAPTCHA off: 2,103 after FC2.

- FC4 (M, ~400) after FC3: the CAPTCHA question. `auth.php` (`get_captcha_fields()` split into place and question), `form_values.php`, the script.
  - Tests: a used, wrong and old question; 21 tabs; staff; a provider; no question in any copy on disk. At 360 and 1,280 px, in Arabic, by keyboard; layout shift 0. Measured: 2,103. A visitor notices the question coming at the first touch.

- FC5 (M, ~450) after FC2: public events. The gate and the key take `?id=N` and `?id=N&recurrence_number=M` as the calendar and the sitemap write them, for an event that is shown; `private` for a proxy, as a record. `page_cache.php`, `router.php`, `widgets.php`, `event_ticket_form.php`, `reserve_calendar_event.php`. "Back to Calendar" comes from the browser's `sessionStorage`; without scripts there is no link on a kept page.
  - The copy ends when the sale closes and when the event ends; a date that fills or frees marks the cache (`pg_reservation_spots_write()`).
  - Tests: a made-up id, another order of the query, a past and a full date, two calendars. Measured: 2,175.

- FC6 (S, ~80) free now, beside FC1; it lands in the same train as FC2 or before it, never after: with FC2 alone a shop with signed-in buyers keeps nothing. A signed-in customer's cart and checkout POST no longer empties the cache; staff's still does.
  - Tests: the list of scripts, a sale to the last piece. Measured on Store: pages kept while ten signed-in buyers shop.

- FC7 (S, ~80) after FC5: a calendar's own address is kept; its script writes the way back. Measured: 2,193.

- FC8 (M, ~500) after FC4 and FC5: the classic catalog, product, form and event pages and the guest comment form (`page-cache-forms-tokens.md`). Measured: 2,197, and the classic sample's 85 public pages (4 kept today).

- FC11 (M, ~250) after FC1, beside the others, before FC9: a visitor who answered the cookie notice gets the kept copy. Files, tests and trial: `page-cache-forms-consent.md`. Measured: the figure of the day for a visitor with an answer too, 0 today.

- FC9 (S, ~150) after all but FC10: the setting is on where the page cache is on; its `pg-switch` row in the Speed card with the sentence of `page-cache-forms.md`; the card's help corrected; the proxy guide's line on prices.

- FC10 (S) after all, by the architect: the rules, the setting's too, into `platform/page-cache-gate.md`, the figures into `platform/page-cache-starter-figures.md`, these files deleted.
