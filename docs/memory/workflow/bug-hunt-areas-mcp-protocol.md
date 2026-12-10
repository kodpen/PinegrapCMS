---
name: bug-hunt-areas-mcp-protocol
description: Bug hunt of the MCP server's protocol layer (includes/mcp/protocol.php, 2026-12-10): four faults fixed (exposed headers, extension origins, body reading, null id), what read clean, what was left
---

## What was the area?
- `includes/mcp/protocol.php`: JSON-RPC reading, the two protocol generations, initialize, the lists, the dispatch of tools/call, resources/read and prompts/get, errors, batching, the version and Mcp-* headers, CORS and Origin. The tool, resource and prompt files were read only (earlier hunts).

## What was fixed?
- A browser-based client could not read `Retry-After`, `X-RateLimit-*` or `X-Request-Id` on an MCP answer: the endpoint's own `Access-Control-Expose-Headers` replaced the API's. Now `pg_mcp_cors_headers()` adds `api_exposed_headers()`.
- A client run as a browser extension or editor view (`chrome-extension://`, `moz-extension://`, `vscode-webview://`) got 403: `pg_mcp_origin_is_valid()` took only http(s). Any scheme now.
- JSON that is no object (`5`, `"x"`, `null`) was -32700 Parse error, not -32600; `[null]` and `[]` slipped past the batch check, and an object with a key `0` was refused as a batch. Now `pg_mcp_read_message()` (pure).
- A request under `"id": null` was run and answered under null; it is refused -32600.

## What read clean?
- Version choice (header, then `_meta`, then 2025-03-26), the initialize answer, the header match and Base64 names, the cursor refusal, cache hints, the JSON encoding fallback, the gate order, GET/HEAD asking for credentials, 202 for notifications.

## What was left?
- `test_mcp_tool_from_route` (`tests/mcp_test.php`) fails when run with the filter `mcp` (a "Guide: store." suffix) and passes in the full run: test order, not looked into. The full suite was green.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/api-mcp-server.md
