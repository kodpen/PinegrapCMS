---
name: api-measure-units
description: The API takes and gives a product's weight in pounds and its length, width and height in inches, and says so: the route table's unit key, OpenAPI, the console and the MCP tools
---

## In which unit is a product's weight in the API?
- Pounds; `length`, `width` and `height` in inches, whatever the site's Units are (`workflow/decisions-made-schema-60.md`). Only `weight` is in the answer (null for none).
- Resources with such a field: `/products` create, update, list and get, and `POST /product-groups/variant-sets`. Orders, shipments, shipping methods, zones and arrival dates hold none; `primary_weight_rate` and `secondary_weight_rate` are per weight point of the product, a plain number.

## How does a route say the unit of a figure?
- `'unit' => 'pounds'` on the parameter's row. `api_param_said()` writes "In pounds." after its description in the OpenAPI document and the console.
- An MCP tool says it once, in its description ("Weight in pounds; length, width, height in inches.", `pg_mcp_tool_units()`): a word on each parameter took the product tools over 4,096 bytes (`mcp-tool-budget.md`). The generic `dry_run` text was shortened to "Check the call, write nothing." for the same bytes.

## What of a proposal over the API?
- The proposal routes (`POST /workspace/channels/{id}/changes` and its twins) also take the unit beside the figure: `workspace/workspace-change-measures.md`.

Test: `tests/api_measure_units_test.php`.
