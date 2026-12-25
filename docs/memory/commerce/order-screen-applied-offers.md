---
name: order-screen-applied-offers
description: View Order and its print name every offer applied to an order ("Applied Offers"): whose words, a typed code that is the offer's only name, an offer switched off or deleted since
module: order_view
---

## Where does staff see which offers an order had?
- View Order, card "Order Information", row "Applied Offers" under "Special Offer Code"; the printed order (`print_order.php`) in its payment block. No offer, no row.
- Before (#20407) both named only the code the buyer typed (`orders.special_offer_code`), so an offer without a code, on a product or on shipping, was named nowhere.

## Which offers, and in which words?
- `pg_sw_list_order_applied_offers()`, the reader of the designed order page ([[order-page-names-offers]]): the offers of the lines, of an address's shipping and of the order, each once, in the receipt's order; the offer's message, else its code. No second reader is written.
- An offer switched off or ended since is named; a deleted one has no words left and is not, as on the receipt.

## Why does a typed code sometimes read "Applied"?
- An offer without a message is named by its code. When that is the very code the buyer typed, a second row would repeat it: the "Special Offer Code" row then says "Applied" under the code and the offer stands in no list (`pg_order_view_offer_names()`; compared with `pg_list_search_fold()`).
- A typed code whose offer has a message stays in its own row, and the offer is listed by its message. A typed code that applied nothing carries no "Applied".

## What is left?
- The orders' CSV export and the invoice print (`order_invoice_print.php`) carry the typed code only.

Test: `tests/view_order_applied_offers_test.php`.

Related: docs/memory/commerce/order-screen-side-panel.md, docs/memory/commerce/print-order-header-facts.md
