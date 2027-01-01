---
name: product-bundle-parts-told
description: What a bundle does with a part that gives something when sold, a part on pre-order and a part with a price of its own in a market or for an account, and where the buyer reads what the bundle held
module: bundle_parts, bundles, preorder
---

## Which products cannot be a part because of what they give? (#19839)
- One that gives its buyer something when sold: private access, membership days, event tickets, a page by e-mail, a submitted form created or updated, a comment on a page. `pg_order_complete_lines()` reads the bundle's own row, so the part's gift was paid for and never given.
- `pg_product_gift_kinds()` (`includes/fn/bundle_parts.php`) is the one list; `pg_bundle_component_problem()` asks it, so the Bundle card, its search, the API and the design templates follow. A new gift in the completion fails `tests/bundle_parts_told_test.php` until it is listed.
- Reward points, the contact group and campaigns are not gifts here: the bundle has its own.
- The product import writes no contents; a row that would make a part a gift card, a recurring payment, a donation or private access is left out ([[product-bundle-part-switched]]), any other gift it turns on is told on the screens below.

## What of a bundle that already holds one?
- It goes on selling and is saved as before; a copy of it keeps its contents. Only adding one is refused. Private access alone is refused at the next save (`workflow/decisions-made-product-34.md`).
- The Bundle card, the part's own Edit Product screen (with links to the bundles; also after the save that turned the gift on) and the line on View Order name the part and the gift, so staff hand it over.
- Giving each part's gift by itself is not built: mails, tickets, returns and cancels read the order line.

## When does a bundle ship? (#19840)
- On the latest pre-order date still to come among its products, or its own when later (and only until its tracked parts are in stock; its file: [[product-bundle-file-day]]). Read live as `preorder_parts_date` (`pg_preorder_select_sql()`), decided in `pg_preorder_active_date()`; a row rebuilt from a query must carry that column on.
- A bundle nobody can buy (sold out, no back orders) names no date. A part in stock does not count.
- The order line keeps the date. Picking and the automatic label wait for the products the line was sold with (`order_item_components`), not for today's contents.
- A save that moves a part's date queues its bundles for the channels (`pg_bundle_preorder_moved()`).
- The receipt e-mail is drawn before the lines are stored: `pg_preorder_order_line_label()` reads today's product there. Before, no receipt e-mail showed a pre-order note.

## Prices of a part's own? (#19841)
- No price moves. Under the summed price, the Bundle card and "Prices by market" name the markets and accounts in which a part has a price and the bundle has none, five at most and a count, and say it costs the sum there. Without the right to the accounts they are only counted.

## Where does the buyer read the contents? (#19843)
- "Contents: 2 × …" under the line: receipt page and e-mail (HTML and plain text), My Account's order page, Order summary. Token `__item_contents` in the Order View widget and its items list; a design without it, or a page's own layout without `member_line`, gets one block above the order.
- A part reads by the name it was sold under (`order-line-product-title.md`); one sold before that name was kept reads by its product's name of today, a deleted one is "A removed product". An older order without kept contents says nothing.
- `pg_bundle_order_contents()` alone reads it. In the receipt e-mail it takes the bundle's contents of that moment, which the sale keeps right after.
- There is no switch to hide it. The cart line keeps no contents.

Tests: `tests/bundle_parts_told_test.php`. Related: [[product-bundles]], [[product-preorder]], [[market-prices]], [[booking-deposit-order-names-day]].
