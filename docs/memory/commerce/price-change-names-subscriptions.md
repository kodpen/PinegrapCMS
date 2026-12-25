---
name: price-change-names-subscriptions
description: A price changed in a list, in bulk or by an import says how many running subscriptions follow it, from when the new price is charged and whether the customers are e-mailed
module: product_price_subscriptions
---

## What does a quick price change say about subscriptions?
- After the save: "3 subscriptions go on renewing it. Show the subscriptions", then what Edit Product says beside Unit Price ([[subscriptions-customer-price]]): from which renewal a changed price is charged and whether an e-mail tells the customers.
- Many products get one answer: "5 products with a new price have running subscriptions: Tea, Cup, Pot and 2 more. 40 subscriptions go on renewing them." Three are named.
- Before, only Edit Product said it: a bulk rise of 10% also raised what every subscriber pays, and the answer named the products only (#20702, PR #20817).

## Where is it said?
- Products list: the price cell, and once for a price applied to the selected rows (`ui/list-table-quick-edit-notices.md`); Change Selected (`edit_products.php`), also from Edit Product Group.
- Catalog Manager: the price changed in the list and the bulk edit, as text in `message` and with links in `message_html`. Its bulk edit panel says the count under the amount before Save too (`price_subscriptions_html`), with links that open in a new tab.
- Import Products: one sentence for the file, only when it has a price column. The undo of an import says nothing.

## Which products count?
- Those whose `products.price` is another after the write than before it, up or down. The same price again, a refused change and a donation (its amount is the giver's) say nothing.
- A bundle priced as the sum of its products moves with a part's price: it is read with the part and named, as it is not the product on the screen.
- Subscriptions active or past due, by the condition of the Subscriptions list. The sentence says who renews the product, not that each pays more: an agreed price, a market's fixed price and a subscription in another currency do not follow `products.price`.

## How is it read?
- `pg_product_price_renewed($ids)` before the write: the renewed products with their price and count; null reads all of them (the import, whose products are not known yet). `pg_product_price_told()` after it compares and builds the sentence with `pg_product_off_sale_sentence()` (`new_price`).
- Three queries for any number of products, one when no subscription renews them. Measured with 30,000 subscriptions: 9 ms for 1 product, 21 ms for 500.

## What was left?
- Change Selected's dialog and the import's question before the start say no count: neither asks the server about the products first.
- The API, the Workspace's cards, a scheduled change and a supplier feed do not say it.

Tests: `tests/product_price_subscriptions_test.php`.

Related: docs/memory/commerce/product-off-sale-goes-on.md, docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/product-bulk-price-edit.md
