---
name: bug-hunt-areas-ai-writing
description: The bug hunt of "Write with AI" (product descriptions, browser title and description), 2026-12-01: the area, what it fixed, what read clean
---

## What was the area?
- Named by the architect on 2026-12-01 (area 4): "Write with AI": the product's Short and Full Description, the Web Browser Title and Description of products and pages (`includes/fn/ai_write.php` with the AI marks `pg_ai_fields_*`, `includes/panel/ai_write.php`, `assets/js/pg_ai_write.js`, `assets/js/pg_ai_fields.js`, the buttons in `product_builder.php`, `edit_page.php` and the designer's page settings). Start file `ui/ai-write.md`.

## What did it fix? (PR #12623)
- A spec table in Full Description, Details or a page reached the model with its cells glued ("ColourNavy"): `pg_ai_write_plain()` and `pg_ai_write_html_text()` dropped `</td>`/`</th>` without a blank. Now " | " between cells, a line per row (`pg_ai_write_table_breaks()`).
- A one-line draft kept a label such as "SEO Title:", "Web Browser Title:" or "Meta Açıklaması:" and put it into the field: `pg_ai_write_tidy()` knew only a few labels. It now strips a field word after an optional qualifier (SEO, Meta, Page, Product, Web Browser, Sayfa, Ürün, …).

## What read clean?
- The panel action's parsing and engine choice; who may ask; the per-person limit and the daily counter under flock; the browser's two steps (prompt, finish) and the translation bridge.
- Reading the answer (`pg_ai_write_answer()`: think blocks, code fences, other key names), quotes, Markdown, ordinals ("5. Sınıf"), the cut at a word and the escaped HTML of a description.
- The context ids each screen sends exist on it; the marks follow the text and save on products (group mode included), pages and the designer.

## What was left?
- A Pinegrap AI call that fails still uses one of the day's drafts (the counter is taken before the call). `pg_ai_chat()` holds further calls after a failure, so a run of failures uses few; not changed.
- A table the model itself writes into a description is not split into cells (`pg_ai_write_tidy()`); models asked for plain text do not write one.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/ai-write.md
