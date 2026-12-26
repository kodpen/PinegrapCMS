---
name: withdrawal-links
description: Where the link "Withdraw from contract here" stands by itself (order page, mails, Track Your Shipment, template footers), and the line "No right of withdrawal"
module: withdrawal_links
---

## Where does a buyer meet the way to withdraw?
- While `pg_withdrawal_online_on()` ([[withdrawal-page]]), and for an order `pg_withdrawal_order_state()` calls open: so not one out of its period, cancelled, withdrawn from whole, with only products without the right, of a marketplace or the counter. A business buyer is served alike.
- Order View widget: the default part `pg_sw_part_order_withdrawal()` between the returns and the legal documents (twin `_sdPartOrderWithdrawal()`), flag `can_withdraw_online`, values `__withdrawal_online_url` and `__withdrawal_online_label`. Placed by the address. The classic order view: under the order, a layout file of its own included.
- The sentence that refuses the customer's own cancel carries it too ([[customer-cancel-nothing-given]]).
- Track Your Shipment: under the form. The order just found opens there without typing again: `track_shipment.php` writes the proof into the session `withdraw.php` reads.

## Which mails carry it, and who may open the order by it?
- The receipt (HTML, plain text, a layout of its own, the widget's e-mail), the "Order Shipped" and "Order Delivered" mails of a profile, and a flow's e-mail to the buyer within a day of the shipment or delivery that started it.
- `pg_withdrawal_mail_url()` gives the signed address only to the order's billing address or `pg_order_mail_address()`, and only where nobody gets a copy. Any other mail gets the page's plain address, which asks for number and e-mail.
- So while the function is on the receipt is sent apart from its BCC copies (`pg_order_receipt_copies()`, `$apart`); the store's copy has no link. A profile or a flow box with a BCC carries the plain address.
- The signed address opens the withdrawal page of that one order, with the buyer's name and address filled in, to whoever holds it, a person the mail was forwarded to as well. The receipt of a statement always goes to the order's own address too, so the buyer hears of it. A gift's recipient gets none of these mails.
- A page never gets it: only `withdrawal_links.php` asks `pg_withdrawal_signed_url()` (a test holds it), so no page kept for others can.
- A mail whose text the shop wrote gets the link at its end (`ending` of `create_auto_email_campaigns()`, `pg_mail_body_ended()`), before a page's footer.

## How does a template's footer get it?
- `pg_withdrawal_template_footer()` puts it into every shipped template as it is opened (`_pg_tpl_builtin_load()`): after Track Your Shipment, else after My Account, else at the end of the last list. Playground has no such list and sells nothing.
- It stands under the page fact `__shop_withdrawal_online` ([[page-conditions]]): installed always, shown while on.
- A site made earlier or with its own design is not changed: the card in Site Settings gives the address to copy.
- The words are written in the language of the installation, like the footer's other links: on a site with more languages check the translation against the directive's words.

## Where is "No right of withdrawal" said?
- Under the price of a marked product ([[product-withdrawal-mark]]) on the product page and in the cart and Express Order, widget and classic, beside "Tax included" (`tax_note.php`); a group only when all its products are marked.
- Not in lists of products, nor on Order Preview.

## What does it cost?
- Off: no query more on any page (sandbox, 2026-12-26). The switch is read with `currency_sign`, the tax note's setting or the return periods in one query.
- On: 3 queries for a cart, the same for 1 and 100 lines; 1 on a product page, 2 for a group of 100; about 20 on an order page.

## What does the return form say of pieces withdrawn from?
- "Already withdrawn" where a statement alone holds them, "Already in a return" once a return does (`pg_return_held()`, second argument).

Tests: `tests/withdrawal_links_test.php`.

Related: docs/memory/commerce/withdrawal-page.md, docs/memory/commerce/order-withdrawals.md
