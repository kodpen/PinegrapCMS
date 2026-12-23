---
name: visitor-other-currency-hunt
description: Bug hunt of a German visitor paying in EUR on a Turkish TRY shop, landing page to panel (2026-12-23, #18483): display rate and a market's own prices; what was fixed, what read clean, what is left
module: order_currency
---

## What was walked?
- Base TRY, site in Turkish, visitor on `/de/…` in EUR. Twice: EUR only shown (the currency picker's rate), and a market for Germany with a fixed price of 149.00 EUR. Catalog, product, cart, express order, coupon, gift card, shipping, tax, offline payment, receipt, My Account, reorder, invoice, then the panel's orders, View Order, Order Reports and Dashboard.

## What did it fix?
- An order in a market or in another currency on My Account's View Order, the receipt and the invoice: [[order-currency-screens]].
- Struck prices and totals of a market's cart (classic pages, cart widget, the Add to Cart answer, the Cart Link widget): [[market-cart]].
- Reorder, Retrieve, Delete and Print Invoice left the visitor's language; the scripts are in `pg_tr_visitor_scripts()` now.
- View Order's untranslated texts: [[classic-order-pages-language]]. The invoice on a phone: [[order-invoice-print]].

## What read clean?
- With EUR only shown: every step names EUR with the TRY charge beside it; the order is kept in TRY. Shown parts can differ from the shown total by a cent (each amount converted alone), as the page's note says.
- In a market: the rate of the order's day is kept when today's rate changes; the panel's list and View Order print €, reports and the Dashboard sum in base. A gift card's remaining balance stays in base on View Order.
- In the code only: the catalog's price filter, minimum order, legal documents, Book With, the shipping method widget, the return's amounts, the cart quote page (it prints no money).

## What is left?
- The classic `<cart></cart>` region converts a market cart's subtotal twice (#18496); the Order View widget does not ask `pg_order_prints_as_kept()` (#18497).
- Not walked: sorting in a market, quantity prices, the receipt e-mail as sent, a refund through a payment service, a subscription's renewal, a booking or event ticket priced in EUR, a quote's prices, a click from an e-mail link.
