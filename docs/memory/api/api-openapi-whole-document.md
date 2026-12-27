---
name: api-openapi-whole-document
description: tests/api_openapi_whole_test.php builds the whole OpenAPI document with the modules on and off and refuses a PHP warning or a $ref without its schema; a listing's row declared in place
---

## What catches a route whose returns the builder does not read?
- `tests/api_openapi_whole_test.php`: every route and every object of the document, built twice in a process of its own (`tests/helpers/api_openapi_whole_run.php`): with the ERP, the Workspace and the translations, and without them, when flows, mail and data tables bring their own routes. It fails on any PHP notice, warning or deprecation and on any `$ref`, nested ones too, that names a schema the document does not hold.
- `tools/check_api_schema.php` reads the source, not the document: it passed while the fault below was there.

## How is a listing's row described without an object of its own?
- `'returns' => array('list' => array('label' => 'string', 'address' => 'string'))`, as `workspace.screens.find` does: `api_openapi_success_schema()` describes data as an array of that object.
- Symptom before (#21952): the row was taken for a type name, so the log had `Array to string conversion` and the document named the schema `Array`, which does not exist.

## Who else shows returns?
- Nobody: the API Docs screen (`includes/api/console_view.php`) and the MCP tools (`includes/mcp/tools.php`) print a route's texts, parameters and success codes, not the shape of its answer. `api_route_returns_listing()` only asks whether `list` is there.

Related: docs/memory/api/api-openapi-declarations.md, docs/memory/api/api-assistant-tool-routes.md
