---
name: product-review-locked
description: A verified buyer's review keeps its own stars and words (architect 2026-12-13, #15330): Edit Comment draws them as text, no panel save or API update writes them
module: reviews
---

## Who may change a verified review's stars and words?
- Nobody. Architect (2026-12-13, #15330, continuing Ticari Reklam Yönetmeliği 28/B in [[product-reviews-verified]]): the review is the buyer's; the store answers with "Reply from the store" ([[product-review-store-reply]]) and may hide it.
- Still free on such a review: publish or hold (hide), schedule, feature, delete, the display name, the store's reply. A comment with `verified_order_id = 0` (staff, older ones) edits as before.

## Where is it enforced?
- `pg_comment_review_locked()` and `pg_comment_review_locked_columns()` in `includes/forms/comment_form.php`, applied inside `pg_comment_form_save()`, the one writer of Edit Comment and the Comments list's quick edit: message and rating are dropped from the save whatever was posted.
- Edit Comment (`edit_comment.php`): Comment and Rating are text, with one quiet line beneath ("A verified buyer's review keeps their own words and stars. Answer it in Reply from the store."); `pg_comment_form_validate($liveform, true)` asks for no message.
- Quick edit: `pg_comment_quick_row_fields()` offers neither column for such a row.
- External API: `POST /comments/{id}` takes only `published` and `featured`; a `message` or `rating` sent is refused with 422 `unknown_field` naming it (`includes/api/router.php`), and the catalogue line says so.

## Where is it tested?
- `tests/reviews_hunt_test.php` (`test_reviews_hunt_verified_review_words_locked`).
