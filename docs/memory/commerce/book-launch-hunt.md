---
name: book-launch-hunt
description: Bug hunt of a writer who brings out a book (#19349): advance orders in pick waves, the automatic label and the Google and OpenAI feeds; what read clean and what was left
module: preorder
---

## What does the shop do with an advance order before its day?
- It is paid like any order, but there is nothing to send yet: a pick wave and the automatic carrier label leave an address out while every line it still has to send is a running pre-order. Before #19349 the wave listed it and the label was bought minutes after the payment.
- Both read `pg_preorder_address_waits_sql()` and, for the days they look back, `pg_preorder_address_from_sql()` (`includes/fn/preorder.php`). An order older than 365 days (`PG_PREORDER_ORDER_DAYS`) is not looked for.

## What do the product feeds say of a pre-order?
- Google: `preorder` with `availability_date` (its day at 00:00 in the site's time zone); OpenAI: `pre_order`. Before #19349 Google read "in stock" and OpenAI "backorder" of a book not yet out. Item key: `preorder_date` (`pg_product_feed_preorder_date()`), '' when none runs.
- The Merchant Center push leaves `availability` out while a pre-order runs: a pushed value covers the feed's and would outlive the day (`pg_merchant_product_input()`). A push of stock alone then sends an empty `productAttributes`, as an object. This was not tried against Google.

## What read clean?
- Content planned ahead (`page_schedule`), a purchase on account, ordering again and a copied product's pre-order: read in code only, no fault seen.

## What was left?
- Nothing open: the dashboard's "To ship" (#19374), the page's structured data and Edit Product's pill are fixed (`preorder-said-everywhere.md`).
- Not walked on the sandbox: the reader's checkout and mails, the newsletter's sending, the reading with places, the gift, reviews, the English translation and a shop selling the book for the writer.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/shipment-label-auto.md, docs/memory/commerce/pick-pack-waves.md, docs/memory/commerce/product-feeds.md
