---
name: order-access-sale
description: From a page only buyers may open to the product that opens it and back: the refusal and sign-in words, the products named, what a quantity of access gives, held at one, the way back after paying
module: order_access_sale, widgets_order_told
---

## What does a visitor read on a page of a private folder? (#19423)
- Signed out: the sign-in page says "You need access to open this page. Sign in if you already have it." and "Get access:" with links. Signed in without access: the 403 says the same with the links; so does a file ("open this file"). The words fit a course, a club or a download as well as a magazine.
- Signed in, and the folder is ordered already (a pre-order before its day, a payment that has not arrived): "You have ordered this already, and it is not open yet." with the product and "Opens on …" in place of the links, on the page and on My Account after signing in from it (`pg_order_access_ordered()`, #24111). So does a file's own address (#24157): page and file ask the same reader.
- An access that ended keeps its sentence; the links are added when it names nothing to buy again. Ordered again and not open yet: "Your access to this page ended on …. You have ordered this already, and it is not open yet." with the product and "Opens on …", and no link to buy again (`pg_order_access_ended_told()`, page and file).
- Membership days ended, ordered again and not paid: the same in place of the link, on a members' page, its file and My Account's note (`pg_membership_again()`).
- The page's title and folder are never named.

## Which products are named?
- `pg_order_access_sales($folder_id)`: up to three, the cheapest first (architect, 2026-12-24: a month must not hide the year). On sale, granting the folder or one above it, in stock where stock is counted or on back order, with a product page this visitor can open. None: "You do not have access to view this page." and "Sign in to open this page.", no link.
- The price is the visitor's, offers and market included. A file's refusal names no price: `get_file.php` runs without the shop's modules.

## How does the buyer come back to the page?
- The refused address is kept in the session (`order-mail-button-account.md`) through sign-up and checkout. The order page, designed or classic receipt, shows "Open the page you came for" when this visit placed the order, the order sold that folder (or membership days for a members' page) and the visitor may open it now: `pg_order_access_way_back()`. Never in an e-mail.

## What does the quantity of an access give? (#19422)
- Days times quantity, for one account. Cart and checkout say it before payment for more than one piece: "Monthly access: 8 × 30 days for one account" (`pg_order_access_quantity_line()`); membership days too.
- Access without an end is held at 1 in `check_quantity()`, with a sentence that says why, only where it is all a piece gives: a shippable product, a gift card, one that also sells membership days or has a minimum above 1 keeps its quantity (`pg_order_access_one_is_enough()`).
- Create Order says it under the cart line: "20 × 365 days of membership, all for this one customer" (`local_sale_line_notes_html()`, #24113). Before, twenty fees sold to a firm in one line gave its contact twenty years and the screen said nothing.
- `POST /orders` says nothing of it: its result's `warnings` name only what nobody was given.
- Places for several people are a plan, not built.

## And the store API's cart?
- Its `messages` carry the same sentence for each such line: type `info`, code `access_adds_up`, path `lines.<id>` (`api_storefront_cart_access_messages()`, #24113), told as long as the line stands; an `info` never stops the order.
- One sentence for the pages and the API: `pg_order_access_quantity_text()`; the cart's lines: `pg_order_access_quantity_lines()`.

Tests: `tests/counter_sale_line_notes_test.php`, `tests/api_storefront_cart_test.php`, `tests/order_access_sale_test.php`, `tests/file_access_ended_test.php`.

Related: docs/memory/commerce/order-access-account.md, docs/memory/commerce/order-mail-button-account.md
