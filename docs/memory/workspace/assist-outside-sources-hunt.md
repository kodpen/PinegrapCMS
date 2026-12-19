---
name: assist-outside-sources-hunt
description: Bug hunt of the assistant box's outside sources (includes/workspace/assist_outside.php, workspace_flow_assist_outside.js, 2026-12-19): the faults fixed, what was read clean
---

## What was read?
- `includes/workspace/assist_outside.php` whole, `assets/js/workspace_flow_assist_outside.js`, `ws_assist_record_source_read()`, `api_http_request()`'s streamed limit, `ws_mcp_tools_on()`, `ws_mcp_error_text()`, `pg_mcp_client_result_text()`; tests `tests/workspace_flow_assist_outside_test.php`, `tests/workspace_flow_assist_outside_hunt_test.php`.

## What was fixed?
- The Job tab took "user@host.com" (and "https://user:pass@host") as an address: the chip showed, then the save dropped it. It kept "https://host:443/" beside "https://host/" as two chips. A host in Turkish letters (türkçe.com) was refused on the tab and on the server. Now the JS `address()` keeps what `ws_assist_outside_address()` keeps, a host in its own letters as punycode on both.
- A page whose type said UTF-8 but whose bytes were Windows-1254 came out with "?" for every Turkish letter; a `<meta charset="utf-16">` on a byte page garbled it. A UTF-8/16/32 name is now passed over for a body that is not UTF-8 (the `<meta>`, then Windows-1252, read next).
- A page with no charset, or naming ISO-8859-1/-9, lost its curly quotes, dashes and euro sign: read as Windows-1252/-1254, as browsers do. A UTF-8 byte order mark is left out of the text.
- An image or archive served with no type (or as text) reached the assistant as garbled letters: a body with a NUL byte is refused as `type` ("Source not read · not text").
- A "..;" segment (read as "../" by some servers) now matches nothing.
- An MCP service's own error words reached the assistant glued to the site's text, not marked as data: now in `pg_ai_data_block()` like a read.
- Arguments the model sent as JSON text were dropped and the tool called with none: `ws_assist_outside_mcp_arguments()` reads them.

## What was read clean?
- Path prefix "/docs" never matches "/docs-private"; %2e%2e, %2f, %5c climbs refused; other port or https→http refused; upper-case host, trailing dot, fragment, query as documented; userinfo refused.
- Every redirect is matched again, 3 at most, the port and private checks again on each hop; the 64 KB limit stops the stream (`complete`), not after.
- `ws_assist_outside_utf8_whole()` drops 1–3 bytes of a cut letter; MCP text is cut by letters.
- Only tools on without `approve` are given; a server off or gone is not given at run time; a tool name the model invents is refused and logged.
- The record line is built of `lang()` texts and drawn as text.

## What was left, and why?
- A UTF-16 page (NUL bytes) is refused as not text: no site was seen serving one.
- An MCP answer is cut at 65,536 letters, up to 256 KB in letters of four bytes; the tool's "64 KB" speaks of web reads.
