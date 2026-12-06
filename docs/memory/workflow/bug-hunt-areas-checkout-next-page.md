---
name: bug-hunt-areas-checkout-next-page
description: The bug hunt of the next page of a classic checkout step (2026-12-05): no fault found, what was read clean, what is no fault
---

## What was hunted?
- Area 109: `includes/fn/checkout_next_page.php` and `tests/checkout_next_page_test.php`; the callers (`shipping_address_and_arrival.php`, `shipping_method.php`, `billing_information.php` and their widgets) were read only to follow the redirect.
- Asked: step order, what counts as missing, choosing among several designed pages, a binned classic page, a step resolving to its own page, whether the staff warning reaches a visitor.

## What did it fix?
- Nothing: no fault found. The unit tests pass (`php tools/test.php checkout_next_page`).

## Which issues did it open?
- None.

## What was read clean?
- Step order: shipping address goes to shipping method, shipping method to billing information, billing information to order preview; the widget kinds and classic page types match `pg_sw_page_type_widgets()`.
- Missing: 0, a negative or empty id, a deleted row and a binned page (`pg_recycle_page_binned()`, also a page carried in with a binned folder).
- Designed pages: `pg_sw_widget_pages()` leaves binned pages out, `_pg_sw_open_widget_page_name()` drops pages whose folder the visitor may not open and puts the step page's own design first; the id is read back by name, and a binned page's name is parked, so no binned twin is matched.
- Classic fallback: `pg_page_type_live_row()` leaves binned pages out and is only read when no designed page is found.
- A designed page carrying the step's widget and the next step's widget sends the visitor back to the same page, which then draws the next step: intended for a one-page checkout, not a loop.
- Staff warning: only when the found id is 0 and the visitor is signed in with a role under 3 (`USER_ROLE` is the role column, '0' to '3'); a signed-out shopper or a role 3 user never sees it.

## What is no fault?
- A set Next page that is live but in a folder the shopper may not open (a draft, a member folder) is still used: the missing rule is 0, deleted or binned only ([[checkout-step-next-page]], architect 2026-12-02).
- A designed page of another design comes before the site's classic page: the decided order.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/checkout-step-next-page.md
