---
name: erp-lists-on-a-phone
description: ERP lists drawn as a plain table (erp-list-table) at 390 px: a column's own min-width against the 6rem rule, the Name box of Expense categories, where the empty sentence stands
---

## Why does a column's width class do nothing on a phone?
- Below 576 px `backend.src.css` gives every cell `.erp-list-table > tbody > tr > td { min-width: 6rem }`. That selector is stronger than a single class, so `.erp-category-cell-name { min-width: 12rem }` was lost and the Name box of Expense categories was 62 px wide (#20965).
- A column that needs more on a phone is written in the same media block with the same selector and its class: `.erp-list-table > tbody > tr > td.<class>`.

## How is an empty list drawn?
- As the look's empty state (`ws-empty`) in place of the table, as Quotes does ([[erp-quotes-hunt]]). A sentence in a `colspan` cell is as wide as the table's columns and is cut at a phone's edge (#20966: Repeating invoices, Stock counts).

Related: docs/memory/erp/erp-list-screens-look.md, docs/memory/erp/erp-quotes-hunt.md
