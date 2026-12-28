---
name: assistant-reads-page-address
description: Which part of an address's query goes with an assistant's read of a page as a visitor (search, filter, page), what never does, and how the answer names it (#22541)
module: page_as_visitor
---

## What goes with the read?
- The record (`r`, `id`, `recurrence_number`) and what lists and calendars read: search, filter, sort, page number, date, view; the names a classic list prefixes with its page or widget number (`227_query`); the names a designed page's lists give their own page number and URL filters. `pg_visitor_page_query()` and `pg_visitor_page_list_names()` in `includes/fn/page_as_visitor.php`.
- A new parameter a list reads is added to the known names there.

## What never goes?
- Anything else: a token, a signature, another person's order. `meets` ends with "Read without this part of the address: …", names only, never values; a campaign's `utm_` mark is left out without a word, a name that is no name is told as "another".
- Several values under one name (`attr[1][]`) are dropped unnamed.

## Which symptom did it fix?
- Asked how many posts a search shows, the assistant read `/blog?227_query=LifeStyle`, a link of the page itself, and was given the whole first page as the answer.

## Does a search write anything?
- No: a drawing with a search changed no table but `perf_stats` (checksum of all tables, sandbox, 2026-12-28).

Tests: `tests/page_as_visitor_test.php`.

Related: docs/memory/workspace/assistant-reads-drawn-page.md
