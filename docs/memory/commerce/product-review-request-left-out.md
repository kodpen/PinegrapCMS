---
name: product-review-request-left-out
description: Whom the review request e-mail leaves alone (#20548): items reviewed, refunded, of a date called off or still to come, an order with nothing left, a renewal already asked; at the start and at sending
module: reviews
---

## What is the rule?
- Architect (2026-12-25, #20548, agent channel message 8097): what the buyer already reviewed is left out of the request, and an order with nothing left sends none. A renewal asks only while no other order of its subscription did.
- A repeated order that is no renewal is asked about again, once per order.

## What counts as reviewed?
- The product page's own question: `pg_review_eligibility()` answers `reviewed` beside its refusal: a bought order of the buyer that still stands is named by a review of the item. The form may still be open (`refusal` '') while `reviewed` is true.
- A review held for approval or hidden by staff counts: its row is there. A deleted one leaves nothing behind, so the item is asked about again with the next order. One whose order was cancelled, refunded or deleted does not count either, as on the product page.
- By item, as the page takes reviews: any variant of a `select` group is the group; a bundle is its own product, so a review of a part is none of the bundle. A product deleted since is no item of the request.
- The buyer is the account the order's rights belong to (`pg_order_rights_user_id()`). A guest's order starts no request at all, since a guest cannot write a review.

## How is a renewal known?
- `subscription_events` with kind `renewed` and the order's id; the other orders are the subscription's first one and its other renewals (`pg_review_request_subscription_asked()`). Asked means a request that is not cancelled: sent, waiting or paused.

## When is it asked?
- At the start, `pg_review_request_start()`. Nothing left makes no campaign row, so a later shipment of the order may still ask.
- At sending: `email_campaign_job.php` calls `pg_review_requests_close_reviewed()`, which cancels a due request whose items are all reviewed; the present text (`core/campaign-waiting-present-text.md`) lists only what is left. "Send Campaign" in the panel closes such a request too and says why.
- A waiting request changed by hand, or one whose profile is off, keeps the links it was made with while one item is left; so does one sent by hand from the panel before the job or a preview wrote its present text.

## And what was refunded?
- An item whose every unit went back, by a return or by lines, is not asked about, whether refunded before the start or while it waits (`pg_review_request_targets()`): it is no purchase, so the page takes no review. One unit left, or another variant of its group, keeps it.

## And a place on a date that was called off?
- A line whose event date no longer takes place (`pg_review_line_date_gone()`, by `pg_calendar_event_date_gone_now()`) is not asked about, at the start and at sending (#22708).

## And what the customer has not had yet?
- Not asked about either (`pg_review_line_not_had()`): a visit whose date has not begun, also one moved later, and a pre-order that is neither out nor sent ([[vineyard-hunt]]). An order asks once: what comes later is not asked about.

## And when the goods went off sale while it waited?
- Everything it asks about is off sale or refunded: `pg_review_request_close_reviewed()` cancels it, as the page would say "not on sale" and take no review. One product still on sale is asked about alone. Deleted products decide nothing: no row is also what a failed read gives.

## Where does it not apply?
- The survey's review invitation (`pg_feedback_review_url_of()`) is another message and links the order's first item that was not refunded, reviewed or not.
- No flow starts one (`core/campaign-profile-flow-gaps.md`); the API's shipment with `notify` uses the same start.

Tests: `tests/review_request_left_out_test.php`.

Related: docs/memory/commerce/product-review-request-email.md, docs/memory/commerce/product-reviews-verified.md, docs/memory/commerce/subscriptions-renewal.md
