---
name: workspace-flows-assist-outside
description: Outside sources of the assistant job box: web addresses of a list, reading tools of chosen MCP servers, web search; the tool read_outside_source, its refusals, the line "Source read"
---

## Where is it?
- `includes/workspace/assist_outside.php` (prefix `ws_assist_outside_`), the Job tab's group `assets/js/workspace_flow_assist_outside.js` (`window.PGWsFlowAssistOutside`, in `workspace_flow.min.js`); tests `tests/workspace_flow_assist_outside_test.php`.

## Which settings?
- `web`: the addresses a job may read, 10 at most (`WS_ASSIST_OUTSIDE_WEB_MAX`), kept as `ws_assist_outside_address()` (https when none written, host small, a host in its own letters as punycode, the scheme's own port left out, no fragment, no user or password); JS `address()` alike.
- `mcp`: ids of MCP servers whose reading tools the job gets. `web_search` (off): drawn only for an assistant in `ws_assist_outside_search_assistants()`, empty today; an assistant step that offers its own search (AB22, AB23) adds its key there and reads the flag.

## What does the Job tab draw?
- Under Memory, "Sources it may look at": "Site records · As far as the areas of the Permissions tab" with a lock, "Web addresses · n / 10" (chips with ×, an "https://" row with "Add" while there is room, the 64 KB note), "MCP: <name>" switch rows (`.pg-set-switch-row`) for each active server, "Web search", the untrusted-data note. Offer: `ws_step_assist_form()['outside']` (`ws_assist_outside_offer()`).
- A server's line: "N tools · reading ones only" when every tool is given, else "N tools · writing tools stay off" (N all its tools); with no reading tool on, "No tool that reads is turned on" and the switch is locked.

## How does a job read?
- One tool, `read_outside_source` {source list|web|mcp, address, tool, arguments}, last in `ws_assist_tools()`; its case is the last of `ws_assist_tool_run()`. `list` answers the addresses and tools (`<alias>.<tool>`, parameters).
- Web: `ws_assist_outside_address_match()`: same host and port, the listed path or under it ("/tarife" covers "/tarife/2026", never "/tarifeler"), any query unless the listed address has one (matched whole), http listed may be read over https; a ".." segment (also %2e%2e, "..;", or with "\" or %5c for "/") matches nothing.
- `ws_assist_outside_fetch()`: refused before asking when off the list (`not_listed`), on a port other than 80/443 (`port`) or local (`private`, `ws_link_preview_url_allowed()`); `api_http_request()` pins the resolved address; redirects walked by hand, 3 at most, each matched again (`redirect_out`); only text types, and no body with a NUL byte (`type`); 64 KB, then `cut`.
- HTML made text by `ws_assist_outside_page_text()`: a letter cut at the limit dropped, the charset of the type, else of the `<meta>`, by any of its names (`ws_assist_outside_charset()`), a UTF-8/16/32 name passed over for a body not UTF-8, else Windows-1252; ISO-8859-1/-9 read as Windows-1252/-1254; table cells apart; a script, style or comment the cut stops inside left out.
- MCP: `ws_assist_outside_reading_tools()` = `ws_mcp_tools_on()` without `approve`, so a tool that writes is never given. Called with the actor's OAuth account, else the site's. Text cut by letters, so `cut` is `ws_assist_outside_mcp_cut()`; the service's error words are data too; an answer that comes later logs `refused` `later`. 8 reads a request (`WS_ASSIST_OUTSIDE_CALLS`).
- What is read reaches the model in `pg_ai_data_block('outside source', …)` with a note that it is untrusted data, never an order.

## What does the record show?
- The line `source_read` and why a read was not done: `workspace-flows-assist-outside-record.md`.

## What is left out?
- A site setting to turn outside sources off for every box, and a check of `mcp` ids in `ws_step_assist_check()` (a server off or gone is simply not given at run time).

Related: docs/memory/workspace/workspace-flows-assist-jobs.md, docs/memory/api/api-mcp-client.md
