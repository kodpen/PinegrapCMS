---
name: order-history-reorder
description: Reorder of the order history (order_history_reorder.php): what comes back into the new cart, the answers and files of product forms, what is left out and named, two presses (#17589)
module: order_reorder, order_reorder_forms
---

## How do the lines come back?
- `pg_order_reorder_lines()` (`includes/fn/order_reorder.php`) reads the shopper's own lines (an offer's gifts are left to the offer) and each goes in through `add_order_item()`: today's price, market, a recipient when the product ships now, the gift card limit.
- A line that reserved a place keeps `calendar_event_id` and `recurrence_number`; `check_reservations()` then refuses an event that is over or full.
- Before, the lines were written with a raw INSERT: a reserved ticket came back without its event (paid, no place held, no spot counted), and a product switched to shipped goods since had no recipient, so no address was asked.
- Gift card recipients and a chosen payment schedule are not copied: another person's data, a choice of that day. The cart asks for them again.
- A donation's amount: `market-cart-donations.md`.

## Do the answers and files of a product form come back?
- Architect (2026-12-24): yes, against the form as it is today, each file as a copy of its own, so erasing personal data and the 30-day sweep stay as they are. Before, neither came and nobody told the buyer.
- `pg_order_reorder_forms_copy()` (`includes/fn/order_reorder_forms.php`) runs once every line is in the cart, texts first: a copy that fails or is cut off costs no line.
- A field is found by id, else by name (`pg_product_form_answers_matched()`). Left behind: a field that is gone, another kind of field, a choice no longer offered (of several, only that one), a text over today's maximum length, a piece the form no longer asks for. The cart asks for a required one.
- Pieces go one by one; two recipients that became one line follow each other. An answer left empty stays empty, so the field's default value is not offered again.
- A set's parts: once `form_data.part_product_id` exists ([[product-bundle-parts-told]]), their answers stay with the part, times its pieces in the set.

## What about the files?
- Checked as an upload (`pg_pfu_file_refusal()`, room on the disk), at most `PG_ORDER_REORDER_FILE_RATE` an hour per address and `PG_ORDER_REORDER_FILE_SECONDS` a press; the rest is named as not copied.
- Erased, swept or in the Recycle Bin: named as no longer stored. So is a file renamed since the order: its id may be another person's file by now (`pg_order_reorder_file_other()`).

## What does the buyer read?
- One notice: "The details and files of order … were copied into your cart. Please check them before you order.", and that some details were left out; one line for files no longer stored, one for files not copied. It stands where the page's other notices stand (`order-history-next-page-notice.md`).

## What if something cannot be bought any more?
- A product that is gone, switched off or sold out (`pg_order_reorder_line_sold()`), a donation of unknown rate and a refused gift card line are left out and named in the notice: "These products cannot be ordered now and were left out: …". A name the order holds for several products (variants of a set) is followed by the line's code.
- The cart rules (`check_quantity()`, `check_inventory()`, `check_reservations()`) run before the redirect; their notices are shown on the next page.
- When no line is left the shopper keeps the cart they had, no order is written, and My Account says "None of these products can be ordered now.". Before, an empty order replaced their cart under "A new order has been created, and it appears below.".

## What do two presses do?
- One cart: `pg_order_reorder_repeated()` compares the session's last reorder (old order, new cart, time) for 10 seconds, while that cart is active and holds a line. Before, the first of the two stayed as a left cart in the order history and could be mailed a reminder.

Tests: `tests/order_reorder_test.php`, `tests/order_reorder_forms_test.php`. Related: docs/memory/commerce/order-history-next-page-notice.md, docs/memory/commerce/customer-rhythm-reorder-link.md
