---
name: cart-quotes-screens
description: Cart quote list and new-quote form details: the products cell, New link confirmation, a deleted contact, quantity checks and redraw
module: cart_quotes
---

## How does the list keep its columns on screen?
- The Items cell counts the quote's products (its lines), as the Summary of the new cart quote screen, the Workspace tag and the customer card do; it read the sum of the quantities as "{n} product(s)" before #12837.
- Below the count, the first 3 as "name × quantity" and "and N more" (`pg_cart_quote_lines_summary()`), inline after a `<br>`: the list table keeps one line per cell and ends it with its ellipsis; the phone card and the details panel show it whole. In a block (`<div>`) the names were cut off mid-word under the State column (#12837).

## What does an open quote say when its products sell out?
- Under the "Open" badge: "{n} of {m} products cannot be ordered now." or "None of the products of this cart quote can be ordered now." (`pg_cart_quote_unorderable_text()`, read from the same `pg_cart_quote_plan()` as the link), and a line given with fewer pieces by its name and both numbers (#22993). Before #19346 the list said only "Open" while the link refused. A quote holds no stock, and making one for a sold-out product is not refused.

## Whom does a row name?
- `pg_cart_quote_contact_text()`: "name · company", as View Order does, or the one the contact has (#18677; the company was used only when nobody was named). With neither, the contact's number: the e-mail address is never read, as the store's right alone opens the list.

## Which actions ask first?
- New link and Cancel both ask (`data-confirm-content`): either kills the link the customer has. New link asked nothing before.

## What does a deleted contact look like?
- Deleting a contact leaves `cart_quotes.contact_id` (as for orders). `pg_cart_quote_panel_rows()` returns `contact_found`; a missing one reads "Deleted contact" with no link (it showed "#215" linking to a not-found page).

## How are quantities checked?
- `pg_cart_quote_quantity_valid()`: a whole number from 1 to `PG_CART_QUOTE_MAX_QUANTITY` (100000). `pg_cart_quote_lines_clean()` refuses a line or a repeated product's sum past it (`lines_invalid`, screen and API), never cuts it down (100001 was saved as 100000 without a word).
- The refusal says "Add at least one product." or "Each product needs a whole quantity from 1 to 100000."; the form marks the row's own quantity box (`is-invalid`, `max` attribute).
- Boxes start at 1 only on the first open; after a refusal they show what was sent. An emptied box came back as "1" and a second save stored a quantity nobody entered.

Related: docs/memory/commerce/cart-quotes.md
