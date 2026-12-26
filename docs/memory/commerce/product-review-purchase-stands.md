---
name: product-review-purchase-stands
description: A verified product review hides while its order is cancelled or the reviewed item's whole quantity on it is refunded (#7202): pg_review_purchase_stands_sql(), its refreshes
module: reviews
---

## What happens to a review when its purchase falls away?
- Owner decision #7202 (option C, `workflow/decisions-made-product-34.md`): a verified review hides from the product's review thread, the verified filter (Comment Moderation, API `verified`), `rating_avg` / `rating_count` and aggregateRating while its order is not bought (`pg_review_bought_sql()`: cancelled, among others), and while the reviewed item's whole ordered quantity on that order was refunded, by returns or by lines on View Order.
- The row stays, keeps `verified_order_id`, and Comment Moderation's "all" list shows it; a restored order brings it back.

## Which condition decides it?
- `pg_review_purchase_stands_sql($returns)` in `includes/fn/reviews.php`, used by `pg_review_rating_sql()` and `pg_review_verified_filter_sql('yes')`; `$returns` is `pg_review_returns_ready()` (the returns tables exist).
- The units of a line are counted by `pg_order_line_given_back_sql()` (`includes/fn/order_list.php`), the SQL twin of `pg_credit_points_units_taken()`: refunded returns plus the lines a refund by lines noted on `order_refunds.notes`. A return recorded with 0 for units a refund by lines gave back counts them once.
- A refund of an amount, or of the shipping alone, names no unit: the review stays.
- A deleted order (row gone) counts as bought, so deleting an order wipes no review history.
- A refunded return means `order_returns.refunded_at > 0`, not the status: a return closed after its refund keeps the stamp, and a refund the payment service refused clears it.
- The item's lines: `product_id = comments.item_id` for a product, the group's products for a `product_group` review; lines saved for later do not count. The review hides only when every such line's quantity is refunded; an order with no line of the item left does not hide it.

## Does a refunded purchase open a review?
- No: the review form (`pg_review_eligibility()`) counts an order only while it holds a line of the item whose quantity no refund took back in whole (`pg_review_order_item_stands_sql()`, sharing `pg_review_refunded_quantity_sql()` with the condition above). A customer whose every purchase of it was refunded gets `not_bought`.
- Before, such an order opened a review that hid at once, and as the newest free order it was taken over an older one whose purchase stands (bug hunt of agent channel message 10333, #10652).

## When are the ratings worked out again?
- `process_order_cancellation()` and `pg_order_restore_cancelled()` call `pg_review_refresh_order()` (every product on the order); both refunds, a return's (`pg_return_refund_book()`) and the order's (`pg_order_refund_book()`), once the money is known to be back, call `pg_review_order_refunded()`: the ratings, and for an order with every unit refunded the waiting review request and delivery survey (#20684).
- Anything else (an order deleted, sites that cancelled before the change) waits for `pg_review_refresh_daily()`.
