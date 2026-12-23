---
name: list-table-phone-block-value
description: A list card below 768 px: a block value (table, list, pre box, open fold) takes the card's full width; the Audit trail's Changes table wraps; a multi-line quick-edit field fills its column
module: list_table
---

## Where does a block value stand in a phone card?
- Below 768 px a cell whose value is a block (a `table`, a `ul` that is not a `.menu`, an `ol`, a `pre` box, an open `details` fold) takes the card's full width, its label on a line above it: `td:has(table, pre, ul:not(.menu), ol, details[open])` in the list table's phone block of `assets/css/backend.src.css`. The actions cell and "Details" are never such a cell.
- A short value and a closed fold keep the label in the left column (`list-table-phone.md`). The `:has()` is on the cell itself (`css-has-whole-document-restyle.md`).
- From 768 px the cell keeps its place in the table; only the Audit trail's Changes table has rules at every width (below).

## Why?
- Owner (2026-12-04, agent channel message 427, the Audit trail at 360 px): "tabloları da kontrol et onlarda da sorunlar var". A line's Changes fold opened a three-column table in the value column: 158 px, 46 px for the field. The field (`text-nowrap`) ran over Before and After and a value broke every five letters (#13289).

## How does the Audit trail's Changes table read?
- At every width, not only on a phone, the field cell wraps anywhere (its `text-nowrap` is lifted) and keeps its 30 % width; a value breaks at a word end where it has one (`overflow-wrap: break-word`); no cell's text leaves its cell. Rules scoped to `.pg-audit-changes-body > table`, outside the phone block of `assets/css/backend.src.css`; `white-space: normal` on the table lifts the one-line rule it inherits from the list's cell from 768 px (#18289).

## Which other lists hold a block value in a cell?
- Messages > Sends: the Recipients fold (`includes/fn/messages_sends.php`), a list once opened. Checked at 320 and 360 px with #13289.

## How wide is a multi-line quick-edit field in a phone card?
- Below 768 px `textarea.pg-list-table-field-lines` has no minimum width and fills its value column, as the one-line fields do; from 768 px it keeps `min-width: 14rem` in the table (`assets/css/backend.src.css`, after its own rule).
- Symptom (#16500, fixed by #16506): at 390 px the 224 px Description textarea on All Design Files ran about 21 px past the card's right edge and was cut off; Comments, Key Codes, Gift Cards and Themes shared the rule. Checked at 390 and 1440 px, light and dark.

Pinned by `tests/list_screen_phone_test.php`.

Related: docs/memory/ui/list-table-phone.md, docs/memory/ui/list-screen-phone.md
