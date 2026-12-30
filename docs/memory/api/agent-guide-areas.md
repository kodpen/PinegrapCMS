---
name: agent-guide-areas
description: The guide's content, forms and store topics (agent_guide_content/forms/store.php): sections, which tools each names, values read from their registries, money tools named, the store prefixes, bytes
module: agent_guide_content, agent_guide_forms, agent_guide_store
---

## What do the three topics hold?
- Each declares four sections: `records` (the area's records, a line each), `jobs` (the tool for each job), `writes` (what a write needs first), `mistakes` (frequent mistakes). The engine and its rules: `agent-guide-engine.md`.
- content (`pages.`, `folders.`, `files.`): page settings vs layout (a page's text is the designer topic's), folder access rules, upload types, a new page is `design_pages_create` in the drafts folder, `access_widening_refused`, recycle bin and `permanent`.
- forms (`forms.`): form = page, field by name, submission, collection; read `forms_fields` first; the update writes what the create writes; `removed` names what html_allowed dropped; pictures through `files_create` with `form_id`; `send_notifications` only when asked.
- A form without a draft (forms, `writes` step 6): no option has `publishes` false (null when there is no status field or the record page does not filter on it), so its record can show at once; the agent asks the person before the send without `dry_run`. Before that line such a record went live unasked (#17722).
- store (`products.`, `product_groups.`, `inventory.`, `orders.`, `returns.`, `store.`): SKU name, minor units, stock only through `inventory_write`/`inventory_bulk`, order statuses and types, the settings reads (`store_countries` with their states too) and their create/update by name, Idempotency-Key over REST only (a tool call carries none: read the orders or products before sending again), lists that replace.
- Built in AG3, PR #10722. Content's recipe: `agent-guide-content-recipes.md`.

## Which values must follow code?
- The text carries lists other code owns; `tests/agent_guide_areas_test.php` compares them, so a changed list fails the test: folder access rules = `api_folder_access_ranks()` keys in order; upload types = `api_files_allowed_types()`; the forms topic says the update "writes every field the create writes", held to `api_form_submission_update()` checking through `api_form_submission_answers()` (#12583); order statuses = `api_order_statuses()`.
- Every offered route under a topic's prefixes marked `moves_money` must be named in that topic (content, forms, store, erp): in store `orders_create`, `orders_labels_create` and `returns_update` (a refund), in the line telling the agent to ask the person before each call; erp's six in `agent-guide-workspace-erp.md`.
- The start topic's folder access rules are held to `api_folder_access_ranks()` too (guest was missing until #14650).

## Why does store list six prefixes?
- The topic covers stock and variants, so `inventory.` and `product_groups.` sit beside `products.`, `orders.`, `store.` in `pg_agent_guide_registry()`: those tools also end with "Guide: store." over MCP.
- `returns.` since #14650: `returns_update` refunds a return and was under no topic, so it had no "Guide: store." and no ask-first line.

## How large are they?
- Measured at AG3 with every module on: content 2,562 bytes, forms 2,520 (3,552 after FP6, 3,789 with the form without a draft), store 2,375 (2,747 after #14650, 2,784 with `store_countries`; limit 4,096).
- "Guide: <topic>." on the tool list (a space and the line, MCP only): store 82 tools, 1,148 bytes; content 14 tools, 224; forms 11 tools, 154; 1,526 bytes in all. The opening instructions are unchanged (2,859 bytes).

## What is a test-runner trap here?
- `pg_mcp_tool_guide_line()` reads the modules actually on (`pg_agent_guide_modules_on()`); the test runner defines no `ECOMMERCE`, so a store tool gets no guide line there. `test_agent_guide_tool_guidance_line` expects the topic on the modules that are on, not on all of them.
