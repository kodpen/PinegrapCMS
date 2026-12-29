---
name: pasted-order-list
description: An order pasted as a list of codes and quantities (#19418): the one function that reads it, how a line is parted, the box of the Order Form widget, its switch, limit and answers
module: pasted_order_list, pasted_order_site
---

## What is a pasted order list?
- One line for each part, its code and its quantity, typed or copied from a sheet into one box. The lines are read back with the product's name before anything enters the cart.
- Owner (2026-12-26): the same box on the Order Form widget and in Create Order. Why: a repair workshop writes its order as a list; twenty parts could only be added one by one.
- Create Order's window is `counter-sale-pasted-list.md`; this file is the reader and the widget.

## Which function reads a list?
- `pg_pasted_list_read($text, $find)` (`includes/fn/pasted_order_list.php`), for every door; `$find` gives the products the door may name, in one query for the whole list. The door then applies its own rules.
- `pg_pasted_list_codes_sql()` is `pg_product_search_whole_sql()` for many codes: ID / SKU, MPN and GTIN, also without their signs; the barcodes for staff only. `pg_pasted_list_parted()` parts what may go in from what stays.

## How is a line parted?
- A tab or a semicolon parts it for certain: first cell the code, last cell the quantity, what lies between (a name) is not read. A quantity left out is 1; the site's own separators read it (`cart-posted-quantity.md`), so "2,5", 0 and a minus are refused.
- A comma or a blank may be part of the code: every reading is held against the products. "AB-12 2" is two of AB-12 also where an AB-122 exists, as only the first is written so.
- Two readings that fit alike ("AB 1200" with an AB and an AB-1200), or two products with one code, are refused and named, never chosen.
- A first line without a digit whose code is unknown is a heading: left out, and said so. The same product twice is added up. At most 500 lines, 250 characters a line.

## What does the box of the Order Form widget do?
- Setting `order_list` ("Order by a list of codes"), off when missing. It draws a form of its own under the widget, outside its container and so in one of its own (before, it ran edge to edge), posts to `order_form.php`, works without scripts; the form names its widget (`pg_widget_id`) and the handler asks the switch again. A classic Order Form page has no such setting: that needs a column.
- It finds every product the visitor may see in the shop, not only the widget's group. Switched off, in no group that is on, or closed to the visitor (`products-of-a-private-page.md`): the words of an unknown code.
- "Check the list" reads back; "Add to cart" takes only what was read back (`order_list_key`), else the list is read again. The right lines go in, the wrong ones stay in the box. Pressed twice within 10 seconds: added once.
- Refused as when added by hand: stock, a pre-order's limit, too many forms or gift cards on a line. Minimum and maximum are settled by the cart with its notice; product forms are asked there.
- A donation is sent to its own page. A product that is only an event's ticket is refused with the link to choose its date: `pg_event_ticket_only()`, asked once for the list (`event-ticket-only-by-date.md`). What `add_order_item()` itself refuses is read back beside its line (`$kept['refused']`), until the list is checked again.
- 40 lists in 10 minutes for each address (`pg_visitor_write_limits()`, `ord_list`), so that nobody walks through the codes.

## What does it cost?
- 500 lines on a shop of 560 products, sandbox: 0.4 s to read back, 0.4 s to add.

Tests: `tests/pasted_order_list_test.php`, `tests/pasted_order_site_test.php`. Related: docs/memory/designer/order-form-widget.md, docs/memory/data/product-code-spelling-search.md
