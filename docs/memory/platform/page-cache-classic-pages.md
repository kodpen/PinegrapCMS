---
name: page-cache-classic-pages
description: Classic catalog, product, custom form, calendar and event pages and the comment form on a page the page cache keeps: marks, the question in a layout, "Back" from the browser tab, what stays in the session
module: page_cache_catalog, page_cache_forms, page_cache_event
---

## Which classic pages come from the page cache?
- While `page_cache_forms` is on: a classic catalog, its groups and products, a custom form, a calendar at its own address, an event at `?id=N`, and every page with the comment form (classic or designed, comments and product questions). Checkout, cart, order forms and sign-in stay out.
- The classic sample site: 63 of its 85 public pages, 4 before; the other 22 are the ones just named. The 57 starter sites: 2,195 of 2,197; the 2 are forms with a fee (2026-12-27, CAPTCHA on; setting off 1,155).

## What does the comment form need?
- Kind `comment:<page id>`: the token and the CAPTCHA question, no drawn time and no drawing's key. Without scripts `add_comment.php` draws the page afresh (`pg_form_values_again_comment()`); the line stands among the errors, as the classic form prints no notices.

## How is the question found in a custom layout?
- `get_captcha_info()` gives a layout the words, and the layout writes them where it likes: as text, or as the answer box's own placeholder (the sample site's footer). `pg_captcha_layout_emptied()` takes them out there; anywhere else, or twice, the page stays out.
- The answer box in a copy is neither read-only nor disabled: classic themes draw such a box transparent, and on a dark footer it was gone. It only is not `required` until the question comes (`data-pg-required`).

## How does "Back" work in the classic shop?
- Drawn as ever, each item link carries `previous_url_id`, a line of the session's own list of addresses: no copy could be shared, and a product opened from the catalog has a query. With the setting on, a visitor who is not signed in gets plain links; the page's script keeps in the tab's `sessionStorage` (`pg_catalog_back`, the last fifty) which page led where, and shows the button there (`includes/fn/page_cache_catalog.php`). Without scripts there is no button; the catalog's menu form keeps none either.
- A calendar page writes its address once the page is read: on the sample site every page shows a small calendar, and the event page overwrote the way back with itself.

## What did classic pages leave in the session?
- A calendar's own view: kept only when the visitor chose one (`?view=`).
- An empty entry of a form that was only drawn (`liveforms.catalog = []`): `remove()` now leaves the session as the page found it on a GET. After a post the entry stays, so the visit stays personal.
- Any of these ended the cache for the visit, whatever the forms did.

Tests: `tests/page_cache_forms_test.php`, `tests/page_cache_event_test.php`. Related: docs/memory/platform/page-cache-site-forms.md, docs/memory/platform/page-cache-form-question.md, docs/memory/platform/page-cache-event-address.md
