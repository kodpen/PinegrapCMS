---
name: shipping-method-rename-warning
description: A shipping method orders already use gets another name: the line on Edit Shipping Method, and the same words in the quick edit, the API and the change card (#20756)
module: shipping_method_rename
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

## What do the other doors say?
- Every door gives the one sentence of `pg_shipping_method_renamed_text()` (`includes/fn/shipping_method_rename.php`), after `pg_shipping_method_has_orders()`; the save goes through in every case. The same name asks the database nothing.
- Quick edit, All Shipping Methods: the answer to a changed Name carries it as a toast (`notice_html`). The list never asks while it is drawn.
- `POST` or `PATCH /store/shipping-methods/{id}` and its MCP tool: `warnings`, a list that is empty when there is nothing to say; a dry run too (`api_answer_warnings()`, `StoreShippingMethodUpdated`).
- The Workspace's change card of the kind `shipping_method`: its warning line while it waits, for who may read its values, and the question of Apply. After it, the writer's `notice`: the applied answer, the card, the record drawer's quick edit and an Undo say it to who holds the right of orders, no decision; a scheduled change says it in the Site Log (`workspace/workspace-change-said-by-right.md`).
- A waiting card asks each time it is drawn: 0.4 to 0.8 s at a million addresses for a method nobody ordered with (above).

## Which doors are left out?
- A create, a delete, a zone's or a rate's change: no name moves. A translation leaves the stored name as it is; the renamed company's list only links to the method's screen; no import and no bulk change writes a method.

Tests: `tests/shipping_method_rename_note_test.php`, `tests/shipping_method_rename_doors_test.php`.

Related: docs/memory/ui/shipping-method-shared-form.md, docs/memory/ui/list-table-quick-edit-shipping-methods.md, docs/memory/api/api-store-shipping-method-writes.md, docs/memory/commerce/papers-a-year-later-hunt.md
