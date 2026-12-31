---
name: counter-sale-overview
description: Start file of the counter sale notes (Create Order, add_order.php, type local): what the counter sale is and which note holds what
---

## What is the counter sale?
- The panel's till: Create Order (`add_order.php`, `add_order.js`) sells to a walk-in customer or an account and writes a local order (type `local`). It runs the site checkout's line stages and rules rather than its own.

## Which note holds what?
- The cart and what completion writes, quantities 0 to 9999, the stock limit: `counter-sale-cart-session.md`.
- A sale completed whose answer was lost on the line, told again: `sales-reps-hunt.md`.
- The line drops while products are scanned: `counter-sale-lost-line.md`.
- Cash rounded to the smallest coin: `counter-sale-cash-rounding.md`.
- Cash received short of the total, the next product's quantity: `counter-sale-cash-and-add-quantity.md`.
- Which contacts a sale may be made to: `counter-sale-contact-rule.md`.
- Currency (the store's base, never the operator's market): `counter-sale-base-currency.md`.
- A currency without decimals (whole yen): `counter-sale-whole-units.md`.
- Back orders sold past the stock: `counter-sale-back-orders.md`.
- Tax switched off in Commerce: `counter-sale-tax-switched-off.md`; a sale to a tax-exempt buyer: `counter-sale-tax-exempt.md`.
- The site checkout's line stages, rights, gift cards refused: `counter-sale-site-line-stages.md`.
- While Commerce is off it is open only with the ERP on (`pg_shop_part_open('counter')`): `shop-off-what-is-owed.md`.
- Focus and keyboard on the Create Order screen: `counter-sale-keyboard-focus.md`; on a phone: `counter-sale-phone.md`.
- A second person of a firm is sold to the firm's account: `erp/erp-firm-second-person.md`; the credit limit: `erp/erp-credit-limit-and-on-account.md`.
- The buyer's phone on the order, and who does not write to it: `counter-sale-buyer-phone.md`.
- The order screen of a counter sale (Walk-in customer, Sold by, Payment): `counter-sale-order-screen.md`.
- Which address the sale's e-mails go to, and the mail when it is paid later: `order-mails-contact-address.md`.
- Goods brought back, recorded by staff: `counter-sale-returns.md`; a unit never handed over, refunded from the till: `counter-sale-refund-by-lines.md`.
- A product that requires another (a deposit): `counter-sale-required-product.md`.
- A customer's list of codes and quantities pasted at once: `counter-sale-pasted-list.md`.
- A pre-order whose day is still to come is sold and waits to be handed over: `counter-sale-preorder.md`.
- A ticket of an event and its date: `counter-sale-event-date.md`.
- What the second bug hunt fixed and read clean: `counter-sale-2-hunt.md`.

## How is a new part added?
- A rule the site checkout already has is called, not copied; a note on it joins this list.
