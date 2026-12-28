---
name: page-number-in-request
description: A script given a page's number names the page only to a visitor who may open it, else one "not found" (404): pg_page_for_visitor(), which root scripts ask it, which read a number otherwise
module: page_answer
---

## What does a script do with a page number from the request?
- It names the page (address, title, text) only to a visitor who may open that page. A number of no page, of a page the script does not serve and of a page the visitor may not open get one answer: `pg_page_not_found()`, "Sorry, the page could not be found.", 404, the same status, headers and body.
- `pg_page_for_visitor($page_id, $page_type, $signing_up)` (`includes/fn/page_answer.php`) gives the page or null. It asks what `get_page.php` asks: `pg_page_put_away()` (archived or in the Recycle Bin, and no edit rights) and `pg_page_view_access()`. No second copy of the rule.
- A designed page with the settings row of that form or checkout step counts as a page of its type; the Shipping Method widget writes no row, so it is looked for on the page and inside its components (`pg_checkout_page_widget()`). Type '' is any page.
- The file is not loaded by `functions.php`: a script that calls it requires it.

## When is $signing_up true?
- Where the visitor is only sent to the page. Architect (2026-12-24): a registration or guest folder opens to anybody who signs up, so its page is no secret and asks for the sign-in itself; a private or membership folder is "not found".

## Which scripts ask it?
- `browse_catalog_menu.php` (a Catalog page; the menu's form sends `pg_lang`, so the menu on `/de/…` leads on in that language; a product group switched off leaves its part of the address empty, as one that is gone).
- `email_a_friend.php` (an E-mail a Friend page; without $signing_up: the mail is sent from there, so the page must be open now).
- `shopping_cart.php` (a Shopping Cart page, asked before the cart is read or written).
- `affiliate_sign_up_form.php` (the page to come back to; one that is not given leaves the script's own screen).
- The checkout's steps, with $signing_up: `shipping_address_and_arrival.php`, `shipping_method.php`, `billing_information.php`; `express_order.php` and `order_preview.php` through `pg_checkout_step_page_known()`. A return from a payment service is held to it too, but the page the order was sent from (kept in the session as `placed_from_page_id`) always counts: a shopper who paid finishes the order though the page was closed meanwhile.
- The next page a step's form posts: `designer/checkout-step-next-page.md`. The start page a link chooses for a new account: `core/start-page-passed-over.md`.
- `order_form.php`, `custom_form.php`, `add_comment.php`, `add_or_remove_watcher.php`, `reserve_calendar_event.php`, with $signing_up: then `pg_page_view_access()` has its own sentence for a registration or guest folder, whose page is no secret. `add_comment.php` asks it before anything the page says of itself.
- `custom_form.php`, a form payment taken back: `pg_form_payment_retry()`; the address kept with the payment comes first.

## Which scripts read a page number in their own way?
- `toolbar.php`, `get_region_content.php`, `get_custom_form_fields.php`, `place_coordinates.php`: a signed-in user's rights to the folder. `places.php`, `prototype_comment.php`, `course_action.php`: rules of their feature.
- A page the site owner chose in a setting (checkout steps, a confirmation page, a next page) is not asked: `pg_live_page_name()`.

Tests: `tests/page_answer_test.php` (`tests/helpers/page_answer_run.php` runs the real folder access over arrays), `tests/checkout_step_pages_test.php`.

Related: docs/memory/platform/region-asks-the-pages-right.md, docs/memory/platform/short-link-closed-destination.md, docs/memory/platform/folder-access-readers-hunt.md, docs/memory/waf/email-a-friend-hunt.md, docs/memory/commerce/item-gone-page-head.md
