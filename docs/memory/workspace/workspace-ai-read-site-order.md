---
name: workspace-ai-read-site-order
description: The order Pinegrap AI's read_site lists come in: newest first wherever the route can sort, said in the tool and in the answer's order; last changed against last added; the Recycle Bin's pages left out
---

## Which order does a list come in?
- The newest first. A route that walks the oldest first is sent `sort=newest` (`ws_ai_reads_list_view()`): products, product groups, attributes, stock, commissions, recurring commissions, offers, pages, folders, menus, files; orders `placed_desc`. The others are newest first by themselves.
- Not by time at all: stock locations, supplier feeds and the store settings (by name, or in the order of their screen; adjustments of the ship date by postal code). Their routes take no sort, and list everything at once.
- `site_content` with a text: the nearest to it first; without one the last added first.

## Where is it said?
- In the first page's answer, as `order` before the rows (`ws_ai_reads_order()`), and in one sentence of the tool (`WS_AI_READS_ORDER`), about 230 characters, instead of a word at each of its 36 kinds. A side read's tool goes without that sentence and has `order` from the list it opens.

## Is the last changed the last added?
- Not always: products, product groups, pages and offers walk by their last change, and a bulk change of prices or an import moves many at once. The tool's `sort` takes `added` for those four ("the product I just added"), sent on as `sort=added`; `changed` or nothing is the last change. The answer's `order` says which of the two it is.

## And pages in the Recycle Bin?
- Left out (`recycled=false`, a parameter of `GET /pages`); `status` recycled lists those alone.

## Why was it changed?
- #22211: asked for the last two products and pages, two answers of five named the oldest ones, and a right one read the whole catalogue for 199,000 to 218,000 tokens.

Tests: `tests/workspace_ai_reads_test.php` (a kind whose route takes a sort and is read the oldest first fails). Related: docs/memory/workspace/workspace-ai-read-site.md, docs/memory/api/api-list-newest-first.md
