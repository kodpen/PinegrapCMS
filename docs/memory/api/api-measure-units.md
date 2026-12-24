---
name: api-measure-units
description: Units of a product's weight and sizes in the API: stored pounds and inches, weight_unit and dimension_unit on a write, the unit named in every read, units=site, the site's choice in /meta
---

## In which unit is a product's weight in the API?
- Pounds, and `length`, `width`, `height` in inches, whatever the site's Units are: running clients write them so (`workflow/decisions-made-schema-60.md`; direction of #19887).
- A write may name its unit: `weight_unit` (kg, g, lb, oz) and `dimension_unit` (cm, mm, in). Converted by `pg_measure_with_unit()` to four places; an unknown unit is 422, and so is a figure the column cannot keep (over 99999999.9999 lb, or so small it would be stored as 0).
- A product answer (list, single, a variant, which is a product, and what a write answers) carries `weight` with `weight_unit` ("lb") and `length`, `width`, `height` with `dimension_unit` ("in"); a figure of 0 is null. The three sizes were missing until #20031: a client could write them and not read them.
- `units=site` on `GET /products` and `GET /products/{id}` answers in the site's choice, in the figure Edit Product shows: kg to four places, cm to three, so 12.5 cm comes back as 12.5. In inches it is what the column keeps (12.5 cm is 4.9213). The answer of a write is always in pounds and inches.
- The site's choice: `ecommerce.weight_unit` and `ecommerce.dimension_unit` of `GET /meta`.
- Code: `includes/api/product_measures.php`.

## Which routes take these fields?
- `POST /products`, `POST`/`PATCH /products/{id}`, `POST /product-groups/variant-sets` (shared by its variants). A new route that writes them calls `api_product_measures_or_fail()` before it reads the figures.
- None for shipping containers, orders, shipments, shipping methods, zones or arrival dates; `primary_weight_rate` and `secondary_weight_rate` are per weight point of the product, a plain number. Webhooks `product.*` and the storefront's own answers carry no weight and no size; no list filters or sorts by it.
- Proposals, bulk rows included, take the unit beside the figure instead ("300 g"): `workspace/workspace-change-measures.md`.

## How does a route say the unit of a figure?
- `'unit' => 'pounds', 'unit_by' => 'weight_unit'` on the parameter's row. `api_param_said()` writes "In pounds, unless weight_unit is sent." in the OpenAPI document and the console.
- An MCP tool says it once, with the site's own choice ("…; this site's screens show kg and cm.", `pg_mcp_tool_units()`): a word on each parameter took the product tools over 4,096 bytes (`mcp-tool-budget.md`).

Tests: `tests/api_measure_units_test.php`, `tests/api_product_measures_test.php`.
