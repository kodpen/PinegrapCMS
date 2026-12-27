---
name: assistant-tool-answer-size
description: How long the answers of the reading tools of Pinegrap AI and model assistants are on a full site, and how one over 12,000 characters is cut by its shape, with rest for what was left out
---

## How is a tool answer over 12,000 characters cut?
- By its shape, in `includes/workspace/ai_answer_shapes.php` (pure functions, PR #21393). `ws_ai_step()` passes every result through `ws_ai_answer_shaped()`; `ws_ai_tool_message()`'s cut in the middle of a word is left for a tool that is not in `ws_ai_answer_reads()`.
- A list keeps its first rows whole and says "1 to 34 of 153". A record keeps its short fields whole, and its long parts share the room. Texts over 600 characters within rows (a canvas layer's markup) are given as their size.
- `read_page`: the HTML whole or not at all, never half of it; its CSS goes first, then the outline takes the HTML's place, for a `node` that element's own.
- `read_channel`: the newest messages whole, the earlier ones counted (`ws_ai_answer_channel()`). Before, the newest messages and the tasks were what the cut lost.
- An answer that fits is sent byte for byte as it was.

## How does the assistant ask for what was left out?
- What is missing stands first, in `left_out`, each with its `rest`: the same call with `rest` "read.items:35", "layers.4.markup", "css", or in a channel "before:242".
- The tool runs again for the same person with the same rights; only the part shown differs. `rest` is a string argument of the reading tools alone (`ws_ai_answer_rest_told()`), about 150 characters of a request.
- A new reading tool whose answer can be long is added to `ws_ai_answer_reads()`; one that pages by itself (`next`, `more`, `not_shown`) needs nothing.

## Which tools were over it?
- Measured on a full test site, 279 asks, 12 over (2026-12-26, characters wanted): `read_canvas` of 30 layers 95,524; `read_channel` 29,462 (100 messages 49,134); `read_site` of an order with 153 lines 46,583, of a menu with 140 items 41,129; `read_page` of a designed home page 38,038; `read_report` traffic of a year by day 19,729; `find_text` 14,800; `search_records` of 10 products 13,637; `read_record` of the order 13,317; `search_messages` of 30 12,231.
- Everything else fitted, the lists of `read_site` and `read_module` just under it (8,000 to 11,000), as they drop whole rows themselves (`not_shown`). About 2.2 characters a token.
- `read_record` reads an order's first 100 lines; over the room it says how many there are and that `read_site` reads them all.

## Are the same reads over the Site API and MCP cut?
- No: an MCP answer is always whole JSON, its lists paged by `limit` and `cursor`. They are long all the same (characters, defaults): `products_list` 76,036, `design_pages_get` 66,184, `orders_list` 54,944, `workspace_messages_list` 95,910 for 50 messages and 390,411 for 200; `workspace_channels_context` 31,735. The body is twice that, as `structuredContent` repeats the text.

Related: docs/memory/api/mcp-tool-budget.md, docs/memory/workspace/ai-read-file.md, docs/memory/workspace/assistant-side-read.md
