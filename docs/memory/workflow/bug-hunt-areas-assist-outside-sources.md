---
name: bug-hunt-areas-assist-outside-sources
description: Second bug hunt of an assistant job's outside sources (2026-12-08): port refusal, charset names, MCP cut by letters, a deferred MCP call's line; the record's refusal text left as #14512
---

## Which area was it?
- "Sources it may look at" on the Job tab of "Complete with an assistant" and the tool read_outside_source: `includes/workspace/assist_outside.php`, `tests/workspace_flow_assist_outside_test.php`. The first hunt of the same file: `bug-hunt-areas-assist-outside-page-text.md` (PR #14439).

## What was fixed?
- A listed address on a port of its own (`https://x.com:8443/`) is kept by the box, but every read was refused as "an address of a local or private network", which it is not. It is now refused as `port` with its own text (only 80 and 443 are read).
- A page naming its charset by another of its names (`latin5`, `cp1254`, `utf8`) was read as Latin-1, so Turkish letters came garbled. `ws_assist_outside_charset()` matches mbstring's aliases.
- An MCP tool's text is cut by letters, but `cut` compared its bytes with the limit: a whole Turkish answer over 64 KB in bytes was marked cut ("the rest did not fit"). `ws_assist_outside_mcp_cut()` counts letters and the closing "…".
- An MCP call whose answer would come later left no "Source read" line though the service was called; it now logs `refused` `later`.

## What was read and found clean?
- Address keeping and the list, the match (host, port, path, query, http over https, climbing paths), the redirect walk, the private refusal, the type check, the 64 KB web cut, the 8 reads a request, the reading tools without `approve`, the list answer, the data block and its note, the settings' three keys in `ws_step_assist_normalize()`, the long-page regexes (no backtrack failure at 64 KB).

## What is left, and why?
- The record draws every refusal, also a 404 or a failed service, as "Outside its permission": `ws_assist_record_source_read()` is in `assist_record.php`, outside this hunt's files: issue #14512.
- A host written in its own letters (`çiçek.com.tr`) is refused by the box, here and in the Job tab's JavaScript (`workspace_flow_assist_outside.js`), though the fetch could read its xn-- form; a fix needs both, left for a step on the Job tab.
- No sandbox run: the fixes are pure functions and log lines; no live MCP call.
