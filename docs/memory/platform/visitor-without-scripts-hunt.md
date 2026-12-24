---
name: visitor-without-scripts-hunt
description: Bug hunt of a visitor without cookies or scripts, with a tracker blocker, in an in-app browser, or on a page left open overnight (2026-12-23, #19086): what was fixed, what read clean, what was left
module: classic_catalog, widgets_booking, widgets_error, widgets_referral, place_list, core
---

## How is it walked?
- Playwright on the classic starter site and on the Salon design: `javaScriptEnabled: false`, aborted requests for `pg_consent`, `pg_vitals` and the like with a `localStorage` that throws, and the session cookie deleted while a page stands open. Compare the visible texts with those of a normal visit.

## What does a visitor without scripts get now?
- Classic pages: the menu, the product and article lists laid out by masonry, a section's picture and the card fields of the payment step. All were hidden until a script ran, so the shop showed a spinner. One `@media (scripting: none)` block in `livesite.src.css` and `frontend.src.css` with their `.min.css` twins, so running sites get it too.
- Designed pages: a phone's menu, closed answers, tabs, drawers, drop-downs and slides stand open: the same media query in `themes/base.css`. No `!important` there, it would break the wide menu bar.
- A page's picture (`design_preview.php`) runs no script either: it carries `data-pg-still` on `<html>` and stays as before.
- The booking widget says that JavaScript is needed and shows the services only (`pg_booking_widget_no_script_html()`).
- The options of a classic product page are posted as `attribute_<id>`; `catalog_detail.php` finds the product from them when `product_id` is empty (`pg_catalog_posted_options_product_id()`). Before, every choice was refused as incomplete.
- The options of a designed product page are posted the same way (`_civ_expand_variant_attr_markers()`), and the option seen chosen decides which product goes into the cart (#19180). Before, the variant drawn first went in, at its price.

## Where does "Go back" lead after a refused form?
- A designed error page's `^^__back_url^^` link goes back in the browser's history (`pg_sw_error_back_links()`). Its address opened the form afresh, empty; history gives it back with the text and a new token. The address is for a window of its own and for no scripts.
- `output_error()` adds a `<noscript>` line to a message with a `javascript:history` link: use the browser's own Back button.

## What about a blocker and an app's browser?
- "Map of places": where `pg_consent.js` was kept away (`#pg-cc` without `data-ready`) the "Show the map" button did nothing; now a line says why there is no map.
- The referral link's Copy said "Copied" also when the clipboard was refused; a comment's Share did nothing when the share sheet was refused. Both try the next way.

## What read clean?
- Without scripts: contact form, newsletter, comments, sign-in, sign-up, search, cart, classic checkout to its payment step, a designed checkout paid offline to the order page.
- An ended session: contact form, comment, sign-in, add to cart: refused with a reason, the text kept by Back.
- A blocker with storage that throws: no text lost and no new script error on either site.

## What was left?
- #19181 the cart of an ended session (needs a decision), #19182 Google sign-in inside an app, #19184 a chat picture.
- Not tried: a real in-app browser, a form with a file, a payment gateway, gift registries, a Bootstrap modal without scripts (it stays closed).

Tests: `tests/visitor_without_scripts_test.php`.

Related: docs/memory/platform/visitor-blocks-cookies-hunt.md, docs/memory/core/refused-form-reason.md, docs/memory/designer/error-page-widget.md
