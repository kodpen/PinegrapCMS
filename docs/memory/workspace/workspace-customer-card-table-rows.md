---
name: workspace-customer-card-table-rows
description: The customer card's Table rows section (tables-more TBM6): the latest workflow table rows that link the customer or a tie, each with its stage, table and day; card only
---

## What does the section show?
- On the customer card of a channel's Summary tab, after Customer visits: the latest 5 workflow table rows that link the customer or one of its ties in a record link cell, the latest changed first. A sales pipeline's deals (`workflow-table-starters.md`) show here.
- Each row: its title (first filled text cell, else "Row n"), its stage, its table's name, the day it last changed, and a link to its row form (`workspace_wtables.php?id=T&row=R#ws-wt-row-form`).
- The stage is `ws_wtable_row_status_text()`: the label of the choice the first status column holds, in column order; an empty or removed choice gives way to the next status column; '' when none.
- No rows: no section. The section is on the card only, as the visits: the API's customer summary keeps its sections.

## How is it read?
- `ws_customer_table_rows_read()` (customer.php): members of the Workspace only; the newest 500 ws_refs tags with source `wtable_row` of the customer's records, then `ws_ref_rows_open()`, which keeps a row only where the reader reaches its table and the row still links the record.
- The records are `ws_customer_ref_records()` (pure): the customer, its contact, users and current accounts. The customer history reads by the same list.
- `ws_ref_rows_open()` gives each row its `status` too.
- Laid out by the pure `ws_customer_card_table_rows()`; drawn in `workspace_customer.js` (`sections.table_rows`, string `cust_table_rows`).

## Tests and what was not checked live
- `tests/workspace_sales_pipeline_test.php`.
- No running site: never run against a database or in a browser.

Related: docs/memory/workspace/workspace-customer-card.md, docs/memory/workspace/workflow-table-starters.md
