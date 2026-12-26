---
name: mcp-brief-params
description: The route key mcp_brief: shorter parameter words for a tool with very many parameters (products_create, products_update), so that it stays under 4,096 bytes while OpenAPI keeps the full text
---

## What does a route do whose tool passes 4,096 bytes because of its parameters?
- First move reference text to `details` (`mcp-tool-budget.md`). When the parameters alone are too long, the route gets `mcp_brief`: a map of parameter name => short words, '' for none (a name that says it all).
- `pg_mcp_param_brief()` in `includes/mcp/tools.php` then writes the short words into the tool and leaves out `minimum`, `maximum`, `maxLength` and `maxItems` of every parameter of that route. The OpenAPI document keeps bounds and full descriptions.
- The bounds still hold: the router refuses a value outside them with a sentence, for MCP as for REST.

## Which routes use it?
- `products_create` (4,079 bytes), `products_update` (4,087 bytes), `product_groups_variant_sets_create` (3,787 bytes) and `products_sale_settings_update`, the route of the sale settings that did not fit into `products_update`. A further field has 17 bytes left on the first and 9 on the second: shorten another word in the map first.
