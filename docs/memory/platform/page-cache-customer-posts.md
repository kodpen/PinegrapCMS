---
name: page-cache-customer-posts
description: Which POST of a signed-in customer empties the page cache and which does not: the list of cart and checkout scripts, what a sale, a cancellation or a comment marks itself, the test a new script fails
module: page_cache, page_cache_sale
---

## Does a customer's purchase empty the page cache?
- No (#21717). A POST of a signed-in customer to one of `pg_page_cache_customer_scripts()` (cart, checkout, their own order's cancellation, address book, currency, market) leaves the kept pages alone; the same POST of staff empties them. Before, each Add to Cart and each checkout step emptied the whole cache.
- Staff is who has work in the panel (`pg_user_has_panel_access()`): a User with one panel area or an editable folder counts.
- Every other script empties it as before, whoever is signed in: a form, a comment, My Account's profile, a booking. In doubt a page is drawn anew.

## What does a sale mark itself?
All of these mark for a guest, the job and a payment service's message too:
- A product that sells out or comes back, also at one location: `pg_order_complete_line_stock()`, `pg_stock_put_back_units()`, `pg_product_stock_changed()`, `pg_bundle_refresh()`. Not each piece: the number left waits for the lifetime.
- An event's date that is full or has a place again, for a ticket kind of several places too: `pg_reservation_spots_write()`.
- A ticket kind at its most per date, a pre-order at its limit, an offer at its last use for the whole shop: `pg_page_cache_order_sold()` (`includes/fn/page_cache_sale.php`), once an order's lines are done.
- A form record or a comment the order writes, and a record whose fee is paid.
- Every cancellation and every refund, always: they give back stock, places, pre-orders, an offer's use, and take reviews out of a rating.
- The site's own code before or after an order (the order pages' hooks): always, since it may write anything.
- A guest's comment or review that is published at once (`add_comment.php`); before, it waited for the lifetime.

## What waits for the lifetime?
- The number left, "Frequently bought together", likes, a guest's form record in a list.
- No public page shows "sold n times", a best-seller list, a poll or an auction. One that is added marks the cache in the writer.

## Which price does a buyer pay?
- The cart works out the price from the database at every step, as before. A kept page follows a changed price by the marks of [[page-cache-invalidation]]; an offer's last use now marks at once, not at the job's next tick.

## What must a new script do?
- `tests/page_cache_customer_posts_test.php` finds every script of the web root that reads a POST and asks for no panel right, and fails for one that is not in its list. Say there what it changes on a public page and what marks it. It empties the cache until it is also added to `pg_page_cache_customer_scripts()`.
- That list takes only a script whose every change on a public page marks itself.

## What was measured?
- The Store template on a sandbox, footer form and the cart buttons of the lists taken out of the copy (16 of 36 pages kept), ten signed-in buyers placing 20 orders of two products while a visitor read the 16 pages (2026-12-26): before, the cache was emptied 60 times and 5 of 32 answers came from it; now 0 times and 112 of 112 (confirmed 1, 2026-12-26).
- The last piece sold drew the list with "Out of stock" at the next visit, its buyer's cancellation took it off again.

Related: docs/memory/platform/page-cache-invalidation.md, docs/memory/platform/page-cache-background-writers.md, docs/memory/commerce/sold-out-and-back-hunt.md
