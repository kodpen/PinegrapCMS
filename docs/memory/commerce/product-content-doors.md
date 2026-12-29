---
name: product-content-doors
description: A product's content (250 g, 0.75 l) in Import and Export Products, the products API and MCP, the storefront cart API and on an assistant's change card: what each door takes, empties and refuses
module: unit_price
---

## Where can a product's content be written beside its own screen?
- Import Products, `POST /products` and `PATCH /products/{id}` with their MCP tools, and an assistant's change card (#19491, PR #22870). Before, only a copy of a product carried it.
- One rule for all: `pg_product_content_parse()`. What a person writes goes through `pg_product_content_read($text, $unit)` first, which takes "0,75", "750 ml" in one text and the units people write (`gr`, `L`, `lt`, `adet`; `pg_product_content_unit()`). `pg_product_content_columns()` and `_set_sql()` give the two columns, always written together.

## What does a file do? (`pg_products_import_content()`)
- Columns `content_amount` and `content_unit`, at the end of the export (CSV and XLSX), empty for a product without a content. A file exported and imported again changes no content.
- Both cells empty, or no such columns: the stored content stays, as with every other column. An amount of 0 takes it off.
- One of the two alone goes with the stored other one: "12" on a product in pieces is 12 pieces. A new product has none, so its row is refused.
- No amount with a unit ("250", "oz"): the whole row is left out and named after the import.
- The check before the import reads headings only and says nothing of a cell.

## What does the API do? (`api_products_content_read()`)
- `content_amount` is a number, `content_unit` one of the list exactly: "gr" is refused, with the units named. Both are `null` in an answer for none.
- One field alone goes with the stored other one. `null` or "" for one, the other not sent or null too, takes the content off; `null` beside a value is refused, and so is 0.
- `unit_price` is read only: the price of one base unit in minor units, `null` where the shop window writes none (`product-content-unit-price.md`). It is worked out from `price` as stored, before any offer.
- `/storefront/cart` gives `unit_price_per_base` on a line: from the price the line pays, after an offer on the product and in the cart's currency; an order discount is not in it.
- Product groups and variant sets have no content fields: each variant's is written by `/products/{id}`.

## What does an assistant do?
- One field `content` of the kind `product`, a text such as "250 g", "" for none; the card shows "Content", old to new, a bulk card the first records. A product changed meanwhile makes the card stale, compared as the content reads. It is no column but is kept by the record, so Undo works (tier 2).
- A new product takes it too. The `variant_set` card and a job's `product_new` do not.

## What guards it?
- `tests/product_content_doors_test.php`, `tests/api_storefront_cart_test.php`, `tests/mcp_tool_budget_test.php`.

Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/unit-price-shop-window.md, docs/memory/core/export-import-columns.md, docs/memory/api/mcp-brief-params.md
