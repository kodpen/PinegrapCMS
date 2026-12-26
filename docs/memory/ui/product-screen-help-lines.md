---
name: product-screen-help-lines
description: Create and Edit Product, one help sentence a setting: where the sentences stand, which rows have none on purpose, how the panel's assistant reads them and what it cannot
module: assistant_panel
---

## Which rows of the product screen say what they are for?
- Every setting of `product_builder.php` whose title does not say what it changes for the shop or the buyer. Both screens draw them with `pg_pb_render_product_screen()`, so a sentence is written once.
- None on purpose, the title says it: Product Name, SKU, Unit Price (only its line for variants), Inventory Quantity, the bundle's discount, the private folder, a gift card's Subject and Plain Text, "Where", the barcode box.
- A sentence is short and says what happens, often what "Off" or "Blank" means. Read the code that uses the column before one is written or changed: a wrong sentence is worse than none.

## How is a sentence tied to its field?
- A switch: `'help'` of `pg_pb_render_switch()`; `pgBindFieldHelp()` ties it in the browser.
- Any other field: `<div class="form-text" id="<field>_help">` and `aria-describedby` on the field; `pg_picker_field()` takes `'describedby'`; a radio group names it on its `fieldset`.
- By hand is a must for a box with a unit or currency inside it (`form-ghost`) and for a field with a `title`: `pgBindFieldHelp()` leaves these alone. Tax Rate, Commission Rate Limit, Access duration and four more had a line no screen reader and no assistant could tie to them.
- Two switches with help lines stand in two `pg_pb_render_switch_row()` calls; in one row the second touches the first one's line.
- `tests/product_screen_help_lines_test.php`: each `..._help` a field names is drawn once.

## Why could the assistant not say what "Enable Product Form" does?
- With "Watch my screen" on, it was told each field's label and value but never the help line under it. Now `helpLines()` of `pg_assistant_watch.js` tells it as `Help:` under the field, on every panel screen whose field names a `.form-text` (#21141).
- On a screen too long for the 12,000 characters only as many `Help:` lines go as it takes (`fitHelp()`): one told before first, then from the top.
- Measured on the sandbox (2026-12-25): 5,300 to 8,000 characters as the screens open, 7,300 to 9,700 with every fold open; only with every switch on as well does Edit Product reach the limit.
- It still does not know a row in a shut fold, and with "Watch my screen" off it knows only the screen's name.

Related: docs/memory/ui/product-ease-round.md, docs/memory/ui/field-help-describedby.md, docs/memory/workspace/assistant-screen-view.md
