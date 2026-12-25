---
name: shipping-method-rename-warning
description: Edit Shipping Method, Display Name: changed on a method orders already use, a line says old orders and their papers show the new name too and a new carrier gets a method of its own (#20756)
---

## Why does an old order show a shipping method's new name?
- The order's address (`ship_tos`) keeps the method's id and code, not its name; View Order, Print Order, the packing slip and the buyer's order page read the name of today. An ERP invoice and delivery note already drawn keep the old one on their PDF.
- Owner (2026-12-25): the name stays read from the method and no column is added; the screen warns, so that a new carrier gets a method of its own (poll 531).

## What does the screen do?
- Edit Shipping Method shows the line under Display Name while the typed name differs from the stored one, and hides it when the old name is typed back. It links to Create Shipping Method and never stops the save.
- `pg_shipping_method_rename_note()`: the live region `#name_note` is always drawn (`aria-live`, the field's `aria-describedby`), its words `#name_note_text` are `hidden` until needed.
- A browser without scripts posts `rename_unsaid` from a `<noscript>`; the save then leaves the same words as a notice on All Shipping Methods (`pg_shipping_method_rename_unsaid()`). With scripts there is no second notice.
- Create Shipping Method, and a method no order used, draw nothing.

## When do orders "already use" a method?
- `pg_shipping_method_has_orders()`: one order that is not `incomplete`, `LIMIT 1`, no count. An open cart is no order; a cancelled order is one.
- Asked once, when the screen opens. `ship_tos` has no index on `shipping_method_id`; Architect (2026-12-25): none is added, the screen is opened seldom.
- Measured (2026-12-25, MariaDB 10.11, 1,000,000 addresses and orders, no index): 2 ms for a method in use, 0.4 s for one nobody ordered with (the whole table is read), 0.8 s for one that stands in 10,000 carts only.

## Where else can a method be renamed, with no such line?
- The quick edit's Name on All Shipping Methods, `POST` or `PATCH /store/shipping-methods/{id}` and its MCP tool, the assistant's change card of the kind `shipping_method`.

Tests: `tests/shipping_method_rename_note_test.php`.

Related: docs/memory/ui/shipping-method-shared-form.md, docs/memory/commerce/papers-a-year-later-hunt.md
