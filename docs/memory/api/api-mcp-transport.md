---
name: api-mcp-transport
description: How the MCP server reads a request body (pg_mcp_read_message(): parse error, invalid request, batch, null id, responses), which Origin passes, and its CORS headers
---

## How is one request body read?
- `pg_mcp_read_message()` in `includes/mcp/protocol.php`, pure, tested in `tests/mcp_protocol_test.php`.
- Text that is no JSON: -32700. JSON that is not one object (`5`, `"x"`, `null`): -32600.
- A batch (allowed by 2025-03-26 only) is refused -32600; it is told by the body starting with `[`, so `[]` and `[null]` are batches and an object with a key `0` is not.
- A request's id is a string or integer, never null: `"id": null` with a method is -32600. A message with no method but a `result` or `error` is a response to the server, taken with 202 and dropped.
- Before the bug hunt of 2026-12-10 valid non-object JSON was a parse error and a null id was answered under null.

## Which Origin is refused?
- Only a malformed one (403, `pg_mcp_origin_is_valid()`): any `scheme://host[:port]` passes, and `null`. A client in a browser extension or editor view sends `chrome-extension://`, `moz-extension://`, `vscode-webview://`; until 2026-12-10 only http(s) passed and those got 403.
- Why any origin: the endpoint reads no cookie and grants nothing without a token the page already holds.

## Which CORS headers?
- `pg_mcp_cors_headers()`: `Allow-Origin: *`, POST and OPTIONS, the MCP request headers, Max-Age 86400. The exposed list is `WWW-Authenticate`, `Mcp-Session-Id` plus `api_exposed_headers()` (`Retry-After`, `X-RateLimit-*`, `X-Request-Id`, …), because a list the answer names replaces the API's (`api-http-manners.md`).

## Which protocol version stands first?
- 2026-07-28, pinned by `tests/site_keeper_outside_test.php`: the current one by https://modelcontextprotocol.io/specification/versioning, read 2026-12-27. A newer one is read there before it stands first.

Related: docs/memory/api/api-mcp-server.md, docs/memory/api/api-http-manners.md
