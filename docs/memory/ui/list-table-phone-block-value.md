---
name: list-table-phone-block-value
description: A list card below 768 px: a block value (a table, a list, a pre box, an open fold) takes the card's full width under its label; the Audit trail's Changes table wraps in its cells
module: list_table
---

## Where does a block value stand in a phone card?
- Below 768 px a cell whose value is a block (a `table`, a `ul` that is not a `.menu`, an `ol`, a `pre` box, an open `details` fold) takes the card's full width, its label on a line above it: `td:has(table, pre, ul:not(.menu), ol, details[open])` in the list table's phone block of `assets/css/backend.src.css`. The actions cell and "Details" are never such a cell.
- A short value and a closed fold keep the label in the left column (`list-table-phone.md`). The `:has()` is on the cell itself (`css-has-whole-document-restyle.md`).
- From 768 px nothing changes.

## Why?
- Owner (2026-12-04, agent channel message 427, the Audit trail at 360 px): "tabloları da kontrol et onlarda da sorunlar var". A line's Changes fold opened a three-column table in the value column: 158 px, 46 px for the field. The field (`text-nowrap`) ran over Before and After and a value broke every five letters (#13289).

## How does the Audit trail's Changes table read on a phone?
- The field cell wraps anywhere (its `text-nowrap` is lifted below 768 px) and keeps its 30 % width; a value breaks at a word end where it has one (`overflow-wrap: break-word`); no cell's text leaves its cell. Rules scoped to `.pg-audit-changes-body > table` in the phone block.

## Which other lists hold a block value in a cell?
- Messages > Sends: the Recipients fold (`includes/fn/messages_sends.php`), a list once opened. Checked at 320 and 360 px with #13289.

Pinned by `tests/list_screen_phone_test.php`.

Related: docs/memory/ui/list-table-phone.md, docs/memory/ui/list-screen-phone.md
