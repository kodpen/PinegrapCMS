---
name: product-reviews-hunt
description: Bug hunt of product reviews (2026-12-13): four faults fixed (moderation stars, the assistant's reply, #15330 locked words, #15331 API reviews), what read clean, what was left
module: reviews
---

## What was fixed?
- Comment Moderation (`edit_comment.php`): a review without stars checked no radio, and the filled star is every label's default look, so it read as five stars. With no radio checked the stars are outlines now. Saving never wrote 5: liveform's tag pass unchecks the preset fifth radio when the stored rating is 0.
- Workspace assistant site upkeep: a reply to a product review was a reply comment, which the verified-only thread hid, and the review stayed Unanswered. It writes `seller_reply` now (`ws_assist_up_store_reply()`, `workspace/workspace-flows-assist-upkeep.md`).
- Tests: `tests/reviews_hunt_test.php`.

## Which issues did it open, and how were they settled?
- #15330: staff could change a verified review's stars and words. Architect (2026-12-13): they are read-only, fixed in the same PR ([[product-review-locked]]).
- #15331: `GET /products/{id}/reviews` without `verified` listed staff comments and reviews whose purchase fell away. Architect (2026-12-13): it returns what the thread shows, fixed in the same PR (`api/api-reviews-and-wishlist.md`).

## What read clean?
- `includes/fn/reviews.php`: the gate, `pg_review_eligibility()` (newest free order, refunded lines), the bought, stands and rating SQL, both refreshes and the daily pass, aggregateRating, reply time, photo checks, request targets, URL, fields, lock, once per order, cancel, the created event, the verified filter.
- `add_comment.php`'s review part: the gate after the kind, staff not asked, a question no review, `verified_order_id`, the refresh and the announcement.
- Refresh callers: moderation save and delete, API update and delete, scheduled publish in `job.php`, the assistant's publish, order cancel and restore, refunds.
- The classic block (badge, store reply, stars, form refusal) and the legacy aggregateRating (products only); `_pg_build_product_jsonld()`'s decision; catalog rating tokens and the variant flag switch in `pg_civ_variants.js`; the recent list (no item threads); comment e-mails of reviews.

## What was left?
- A select group's product page shows the default variant's rating, while its reviews are on the group, which has no rating yet (`product-reviews-verified.md`).
- Edit Comment says "Verified purchase: order N" for a review whose order was cancelled or refunded, which the thread hides; the screen does not say it is hidden.
- The rating counts a product's reviews on every page; a page's thread shows its own (`data/comment-page-copy-columns.md`).
