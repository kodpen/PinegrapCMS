---
name: record-drag-from-panel-lists
description: A panel list's row (products, orders, contacts, pages, submitted forms) carries its record's tag, drags into the Assistant column's field; its row menu offers "Ask the assistant" (PP17)
---

## Which lists carry a tag?
- Products (`pg_product_list_row()`, `<#product:N>`), orders (`view_orders.php`, `<#order:N>`, named by the order number, else the customer, else `#id`), contacts (`pg_contact_list_row()` and Hot Contacts' `pg_contact_list_hot_row()`, `<#contact:N>`).
- Pages (`pg_page_list_rows()`, `<#page:N>`, the page's name, `bi-window`), submitted forms (`pg_submitted_form_list_row()`, `<#form:N>`, the form's name then its reference code, "Form" without a name, as the # list names it).
- The File Manager's files and pages: `workspace/record-drag-from-file-manager.md`.
- The designer's Pages window is not tagged: the designer draws no Assistant column to drop into.
- PP17 is finished with these (PP17a #17332, PP17b).

## How does a row carry it?
- A row of the list table driver takes `'ref' => pg_list_table_ref($kind, $id, $label, $icon)` (`includes/fn/list_table.php`, pure): `pg_list_table_row_html()` prints `data-pg-ref`, `-label`, `-icon`; the rows answer carries `ref` and `pg_list_table.js`'s `row()` sets the same on a row read later.
- The kind is one `ws_ref_types()` tags; the icon is the kind's icon there.
- `workspace_ref_drag.js` makes such a row draggable when a mouse first comes over it, and only on a page with a box that takes it (`#assistant_panel`, a channel box): elsewhere a draggable row would only stop its words being selected. A press then drags it only while that box is shown: with the Assistant column closed the row's words select as before (`record-drag-into-talk.md`).
- The link that opens the record (`a[data-pg-open]`, or one to the same address) stands for the row: it drags the tag, not its address. A picture in the row leaves the drag to the row (`draggable = false` at the press). A press in a field (quick edit) selects text and never drags the row (#22626).

## Where does the drag module live?
- In the panel's bundle (`includes/asset_lists/js/backend.txt`), on every panel screen, the Workspace's and a record's drawer included; no longer in `workspace.min.js` (a source sits in one bundle only).
- It runs in the head, so it reads its words when first needed: the Workspace's `ws-config` strings, else the column's `data-pg-ref-words` (`as_drop`, "Drop to talk about it").

## What does the row menu's "Ask the assistant" do?
- `pg_list_row_ask_item()`: a `menu-item` button in `<li data-pg-ref-ask>`; a click (delegated in `workspace_ref_drag.js`) calls `pgAssistantPanel.ask(ref, menu button)` with the row's tag.
- `pg_list_row_ask_menu($items)`: the row's own items then the entry; with no item of its own the whole menu is `data-pg-ref-ask-menu`.
- Both hidden unless the body has `pg-assistant-on`, set by `output.php` on a screen that draws the Assistant column (backend.src.css).

## What changed in the action cells?
- Products: Edit is a `pg-icon-button` link; Print Barcode moved into the row menu.
- Orders: Shipment Tracking is a `pg-icon-button` link with its count; Cancel Order moved into the row menu (`.pg-admin-cancel-btn` still posts the shared form).
- Contacts: Edit is a `pg-icon-button`; the column is 5.5rem (Hot Contacts 14rem) to hold the menu.
- Pages: Edit and Preview are `pg-icon-button` links; Experiments moved into the row menu; the column is 7.5rem.
- Submitted forms: Edit is a `pg-icon-button`; the column is 5.5rem.

## How was it checked?
- `tests/list_row_ref_test.php` (the tag, its printing, the menu, the lists, the submitted form row, the File Manager) and `tests/workspace_ref_drag_test.php` (the bundle).

Related: docs/memory/workspace/record-drag-from-file-manager.md
