---
name: workspace-bulk-create
description: Bulk product drafts (bulk.php action create, PR #2266): one 'bulk' card of up to 200 rows, checks, row place saved before the write, events, card, where a person's own rows come from
---

## What is it?
- A `ws_ai_changes` row with action `bulk` whose spec has `action` `create` and `rows`: one object of field => value per new product. Tasks and plan items go the same way with a card of their own (`assistant-bulk-work.md`). Proposed in the `bulk` object of the answer routes and `workspace.changes.propose`: `{type: "product", action: "bulk", bulk: {action: "create", rows: [...]}}`. No route of its own.

## How many rows?
- At most 200 products (`WS_BULK_CREATE_MAX`; variant products 20, `workspace-bulk-variant-sets.md`); more is refused with a pointer to `import_products.php`. Owner decision 2026-10-27 (`workflow/decisions-made-workspace.md`). Rows together under 4 MB (`WS_BULK_CREATE_BYTES`).

## What is checked, and when?
- At proposal (`ws_bulk_create_input()`): `ws_bulk_create_rows()` (no database: fields the single create takes, `ws_change_value()` shapes, a name on each row, no name twice case-folded), then per row `ws_change_create_check()` (name not taken) and `ws_change_check(…, 'create', …)`, then the rows against each other (`ws_bulk_create_variants()`: the same options in a shared variant set). A refusal names the row (`rows[3]: …`).
- At the write (`ws_bulk_create_row()`): rights (`ws_change_allowed()`), `ws_change_create_check()` and `ws_change_check()` again, since a name may be taken after the card was made; a refused row counts as failed with its reason ("row 4: …").

## Why is a row never made twice?
- `ws_bulk_step()` runs 10 rows a slice (`WS_BULK_CREATE_STEP`) under the change's `GET_LOCK`. Each row's place (`pos`, counted before the row) is saved with `ws_bulk_save_state()` before `ws_change_write()`. A request that dies after the write resumes after that row; never made twice, and that row is named (`workspace-bulk-step.md`).

## What does each product get?
- The single create's writer (`ws_change_write_product()` → `pg_pb_create_product()`): off sale unless the row ticks `enabled`, SEO scored (`pg_catalog_seo_rescore()`), `product.created` per row (owner decision 2026-10-27), audit line as a job.

## May a row carry pictures?
- Yes: `images` in a row passes the single create's check (`ws_pr_check()`: a file the image picker offers, or a drawing of the person's own talk) and is written once that product is made. Options, compare-at price, prices by market and catalog name too: `new-product-options-prices-address.md`.
- `placeholder: true` in place of `images` has the server draw a tile with the product's name: `product-placeholder-picture.md`. Both in one row is refused.

## How is the card drawn?
- Label "New records in bulk"; summary "Make N new records (Product), not on sale", or how many of them go on sale at once; sample (`ws_bulk_create_sample_row()`): the first five as "Product Name: …" over "Product ID / SKU: … · price", or only the SKU where a row has no Product Name; after the price "2 pictures" or "a placeholder picture", then the options, prices and catalog name with their labels, "goes on sale" last; nothing where a row brings none.
- `bulk.create` picks the create texts in workspace.js. The decision reads "N records made, N left out, N could not be made" with up to 30 product tags.

## Where do a person's own rows come from?
- Several lines under `/create product`, or a channel's spreadsheet file: `workspace-bulk-sources.md`.

## How do the assistants propose it? (3c, PR #2286)
- Pinegrap AI: `propose_bulk_change` takes action create and `rows` (a JSON list in a string, decoded in `ws_ai_propose_bulk()` before `ws_bulk_input()`); `ws_bulk_guide()` tells it when for whoever may make products.
- @Claude, applications and MCP: the shared changes text (`ws_api_changes_param()`, api_proposals.php) names `bulk.action` create with `rows` and the 200 ceiling; no route of its own. Licences unchanged.
