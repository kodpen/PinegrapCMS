---
name: workflow-tables-decimals-told
description: A figure typed into a Data table with more decimals than its Number or Money column keeps is saved rounded and the answer says what was kept and where the Decimals are raised (#23245)
---

## What happens to a figure with more decimals than its column keeps?
- It is saved as the column keeps it (`ws_wtable_cell_check()` rounds), and the place it was typed in names the figure kept and the column's Decimals under Columns.
