---
name: checkout-step-next-page
description: A classic checkout step with Next page 0, deleted or binned finds the next step's page; none found: shopper error, staff warning (#12882, PR #12916).
module: checkout_next_page
---

## What was the symptom?
- A designed page with the Shipping Address and Arrival widget and Next page left at "— The page's own setting —" saved the address and sent the shopper to the site's home page: the page row had `next_page_id` 0 and the handler redirected to `PATH . ''`. Billing information had the same hole towards the order preview.

## What is the rule?
- Architect (2026-12-02, PR #12916): a step's next page is missing when it is 0, deleted or in the Recycle Bin (`pg_recycle_page_binned()`), the custom form's rule ([[custom-form-email-and-confirmation-fallbacks]]). Then the step finds the next step's page itself: a designed page holding that step's widget which the visitor may open, one of the step page's design first (`_pg_sw_open_widget_page_name()`), else the site's live classic page of the type (`pg_checkout_classic_page_id()`).
- Shipping address finds shipping method, shipping method finds billing information, billing information finds order preview (`pg_checkout_next_step_map()`).
- Architect (2026-12-02): the editor does not make Next page required; no table or column changes.
- A set Next page that is live but in a folder the shopper may not open (a draft, a member folder) is still used: only 0, deleted or binned counts as missing (architect 2026-12-02, the checkout bug hunt).

## Where is it used?
- One function, `pg_checkout_next_page_id($step, $page_id, $next_page_id)` in `includes/fn/checkout_next_page.php` (pure parts: `pg_checkout_next_page_missing()`, `pg_checkout_next_page_pick()`).
- The widgets call it when drawn: shipping method and billing information post the found id as `next_page_id` (shipping method also stores it as the session's billing information page). The shipping address widget posts none; it only warns.
- The handlers `shipping_address_and_arrival.php`, `shipping_method.php` (billing not complete yet) and `billing_information.php` call it again, so a posted 0 or a page binned since the draw is found too. Nothing joins the next page's name in SQL any more.
- The next page is the one the step's own page has set. A posted `next_page_id` (`pg_checkout_posted_next_page_id()`) counts only when it is that page, or another page of the checkout the visitor may open; a step posted from a page the visitor may not open is answered "not found", as a number of no page is (`platform/page-number-in-request.md`). `shipping_method.php` reads the setting from the widget first, else from the page's row.

## What if nothing is found?
- No redirect to the site root. What the step saved stays; the liveform gets `pg_checkout_next_page_missing_message()` (shopper's words, names no setting) and the visitor comes back to the step's own page. Unknown own page: `output_error()` with the same words.
- Staff (signed in, role under 3) see `pg_checkout_next_page_staff_warning()` in the widget's messages, naming its Next page setting, as the cart widget warns about its checkout page.
- Tests: `tests/checkout_next_page_test.php` (map, missing rule, pick order, handler source guard), `tests/checkout_step_pages_test.php`.
