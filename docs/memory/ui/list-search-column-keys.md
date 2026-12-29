---
name: list-search-column-keys
description: The keys a search column of pg_list_search_where() may carry - expr, in, and, can, term - and what each is for
module: list_paging
---

## What forms does a search column have?
- A string: SQL looked at in every row, written twice for a word with an i (as typed and folded).
- `'expr'` with `'in'`: a column of another table. `'in'` is an open subquery (`id IN (SELECT … WHERE 1 = 1`) that the condition is added to and that is closed after it, so its table is read once.
- `'and'` beside `'in'`: a condition that costs a lookup for each row. It is written after the word, so only the matching rows are asked.
- `'can'`: a callable that takes the word and answers whether to look in the column at all. `array('expr' => …, 'can' => …)` is a plain column otherwise.
- `'term'`: a callable that rewrites the word for the column (an amount without its separators); '' leaves the column out.
- Names and product codes: `pg_name_search_column()`, `pg_product_search_columns()`.

## When is 'in' the better form?
- Over a list that is read whole. For a few rows a plain column that is looked up is shorter (`docs/memory/commerce/orders-search-speed.md`).

Related: docs/memory/ui/list-table-driver.md, docs/memory/ui/server-list-search-negation.md
