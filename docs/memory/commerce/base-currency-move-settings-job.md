---
name: base-currency-move-settings-job
description: The settings' part of the base currency move (BC5b): how amounts in settings, stored sums and points per unit are converted once, what waits for it, the counts and the list to look at by hand
---

## How is it done?
- The tables and columns are one list, `pg_base_move_settings_tables()`; a new setting with an amount of the base is added there. An old amount is told by the copy (`base-currency-move-copy.md`).
- What is converted, how it is rounded and what stays: `base-currency-move-settings.md`.

Related: docs/memory/commerce/base-currency-move-settings.md, docs/memory/commerce/base-currency-move-copy.md, docs/memory/commerce/base-currency-move-parts.md
