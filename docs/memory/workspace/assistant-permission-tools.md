---
name: assistant-permission-tools
description: Every tool that stops for a permission its application lacks raises the card "Permission needed" (a test walks the register); what a flow's boxes need, asked before propose_flow draws
module: assistant_permission
---

## Which tools raise the card "Permission needed"?
- Every tool of the register `ws_ai_parity()` that stops because the application lacks a permission. None answers with a sentence alone.
- `ws_ai_permission_tool_register()` (`includes/workspace/assistant_permission_needs.php`) names each tool's way: `needs` (named before it runs), `refusal` (its own refusal has the shared wording), `own` (keeps its card itself), `ready` (needs only `ws_ai_required_scopes()`), `none`.
- A new tool is added there: `tests/assistant_permission_needs_test.php` is red for a tool, or an `*_offered()` function that reads a scope, with no way named.
- One runner, `ws_ai_permission_tool_run()`, calls every tool of Pinegrap AI from `ws_ai_step()`.

## Why did the assistant say "I cannot" about orders, reports or pages (#19990)?
- What the application could not read was not offered, so the assistant never met a stop and no card came.
- `ws_ai_request_tools($row)` is the one list of a request's tools; `ws_ai_tools_offered()` and `load_tools` both read it. It adds what ONLY the application's permission keeps away: record kinds to `search_records`, reports to `read_report`, `read_page` for the page tools.
- The person lacks the right themself, or the service is not set up: not added, no offer.
- `load_tools` with page tools alone stops at once with the permission. `read_record` runs the same check, but its list of kinds stays as it was.
- A search of every kind that finds nothing names the kinds it did not look in.

## What does it cost in every step?
- Nothing while no permission is missing. `search_records` is always sent: with only the required scopes its longer list of kinds adds about 800 bytes for an administrator, 160 for a user.

## What does a flow's box need of the application?
- `ws_flow_box_needs($kind, $config)`: "Write a post" needs Forms write (a home that is a form) or Pages write (a folder of article pages, home below zero); an assistant's box going through a list needs Forms read or Pages read. Every other kind needs nothing: it runs with the rights of the flow's owner. A new box kind is named there, or the test is red.
- The order of `ws_ai_permission_flow_stop()`, before anything is drawn: the application's permission (card), then a box the person may not use (left out, said by name, no card), then one question: which place the posts go to, or which channel.
- After the yes the request is asked again and the flow is drawn; the answer carries the flow draft card.
- Claude: the same stop in `ws_flow_draft_answer_refusal()`; the card asks for Pinegrap AI's application, which runs the box (`ws_ai_permission_keep(…, 'ai')`). It asks no question there.
- The refusal of a tool in `includes/mcp/tools.php` (`pg_mcp_caller_tool_refusal()`) tells Claude of the card too.

Tests: `tests/assistant_permission_needs_test.php`, `tests/assistant_permission_card_test.php`.

Related: assistant-permission-card.md, workspace-flow-ai-start.md, ../workflow/decisions-made-product-207.md
