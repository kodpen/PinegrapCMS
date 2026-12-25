---
name: print-order-shipping-card-phone
description: Print Order on a phone: the shipping card and a line's answers keep to the width of the items' scrolling box, on screen only; paper is not changed
---

## Why was the address cut on Print Order at 390 px?
- The shipping card stands in a cell across the items table. That table is wider than a phone (about 450 px in a 368 px box, `.print-order-items`), so the card took the table's width and its right-aligned values stood past the edge (#20311).

## What holds the card to the screen now?
- Rules in the style block of `print_order.php`, all under `@media screen`: the box is a size container, and `.print-order-shipping-card` is at most `100cqi` less its cell's padding and sticky at the start edge, so it stays in view while the figures scroll sideways.
- Up to 600 px a line's answers and gift cards (`.print-order-answers`) are at most `62cqi`: they start at the table's second column.
- A label of the card takes its own width, at most half of the card: a long value beside it broke "Adres" inside the word.
- The figures' columns still scroll sideways; that is meant.

## Why not in the row's markup?
- `pg_order_view_row()` is the order screen's too, and an inline style cannot tell screen from paper. Printed on A4 and on US Letter the pages are the same as before.

Related: docs/memory/ui/print-views-light-paper.md
