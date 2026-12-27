---
name: workspace-ai-step-size
description: How big one step of Pinegrap AI's channel, talk, task or note request is: each part's cost, the tool groups its words call for, load_tools
---

## Why was the step made smaller?
- On the test site (2026-12-20) every step of a channel question or a direct-chat turn read 35,000 to 38,000 tokens, and a question that reads records takes three or four steps. The daily tokens count every token read (`workspace-ai-token-counter.md`).
- Plan step PT1 of `plans/pinegrap-ai-dev-trial.md`: a first step reads at most 17,500 tokens.

## What did each part cost before?
- Measured as JSON characters of the request, every gate open on a full site (`tests/workspace_ai_step_size_test.php`): about 75,600 characters, the measured 35,000 tokens (about 2.2 characters a token).
- Tools: 43, 66,500 characters. `propose_flow` alone 19,350 (the box catalogue); canvas tools 12,200; Studio page tools 11,000; `propose_change` and `propose_bulk_change` with their guides 8,500; live page tools 3,800; `read_report` 2,200; mail 1,500; the rest under 1,200 each.
- System text: about 4,500 characters now; before, the changes guide (3,000 to 8,000 by the site's change kinds), the bulk guide (about 2,000) and the scheduled, flow and design lines (about 1,300) were in it too.
- First message: about 4,400 characters, the channel's 3,500-character budget in it.

## What is offered now?
- `ws_ai_step()` sends `ws_ai_tools_offered($row, $state)`: `ws_ai_tools()` built with every gate as before, then `ws_ai_tools_pick()` keeps every tool in no group and the groups `ws_ai_tool_groups_called()` names, in the same order, and adds `load_tools` naming the rest by group in one line. `propose_change` is never left out: without its group it is sent short (`assistant-change-tool-any-words.md`).
- `ws_ai_tool_groups()` (pure): change, task, schedule, flow, runs, mail, report, messages, voice, design, live_page, canvas, picture, document, module, site, screen, post, allowance. Each has its tools, the word stems that call it (Turkish and English, lower case, `İ` read as `i`) and a few words for load_tools' line.
- A task request always takes change and task. Groups loaded earlier are kept in the state as `tools_loaded`.
- A tool in no group is always offered, so a new tool costs every step until it is put in a group.
- Whole lists (`ws_ai_tools_picked_for()`): an MCP server's alias, the daily digest. A flow's job: `workspace-flows-assist-reading.md`. The Studio: page tools, the rest by load_tools (`assistant-studio-records.md`).

## How does load_tools work?
- `{names: [...]}`; `ws_ai_load_tools_run()` asks `ws_ai_tools()` (every gate) again and adds the whole group of each name it may give (`ws_ai_load_tools_groups()`, pure). The tools come from the next step on. A name not given answers an error.
- Named in `ws_ai_tool_names()`; no line of a talk's work list. A tool not offered but called anyway still runs behind its own gate.

## Where did the system text's how-tos go?
- Into the tool they are about, by `ws_ai_tool_told()`: the changes guide and the red-mug example to `propose_change` (`ws_ai_change_tool_guide()`), `ws_bulk_guide()` to `propose_bulk_change`, the scheduled examples to `propose_scheduled_action`, the flow lines to `propose_flow`, the design page line to `read_page`.
- The system text keeps one line on propose_change and one on load_tools, and no word of the request, so it stays the same for every request of a talk (`ai-request-stable-start.md`).

## How big is a first step now?
- Measured 2026-12-27: 19,700 characters for a greeting, 24,300 for an order question (report), 73,900 for a stock change: `propose_change` and `propose_bulk_change` with their guides are about 55,000 now. The test fails above half of the every-tool request.

## What does the stable start lose?
- The tools now follow the request's words: two requests of one talk whose words call for other groups differ from the tools on, so a provider's cache reads less of the second. Requests calling for the same groups start the same as before.
