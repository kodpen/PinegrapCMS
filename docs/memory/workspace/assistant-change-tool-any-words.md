---
name: assistant-change-tool-any-words
description: Pinegrap AI can propose a change whatever verb the request uses: the short propose_change every step is sent, what its first call brings, what sends "I have no tool" back once, what it costs
---

## Why did Pinegrap AI say it has no tool for a change?
- `propose_change` was sent only when the request held a word stem of the `change` group (`ws_ai_tool_groups()`), else it was one name in `load_tools`' line. "Etkinliği cumaya al", "Move the event to Friday" and "bağla" hold none, and the model answered that it cannot instead of loading the tool (#21846, PR #21855).
- A longer word list is no cure: a verb and a language are always missing. Do not add stems for this.

## What is sent now?
- `ws_ai_tools_pick()` puts `ws_ai_change_short_tool()` (`includes/workspace/ai_change_short.php`) in the place of the whole tool when the group is not called for: same name, a few lines, only `type`. It is the same text for every request, so a provider's cache keeps it.
- Whoever may change nothing is sent neither: the pick only replaces a tool that `ws_ai_tools()` gave.
- `propose_bulk_change` and `match_product_pictures` stay named by `load_tools`; the first call loads them with the group.
- The words now decide only whether the guide comes one step earlier.

## What does the first call do?
- `ws_ai_change_short_run()`, called by `ws_ai_tool_run()`, loads the `change` group and proposes nothing, whatever was in the call: the model had not read which fields, units and actions there are.
- Every other `propose_change` of the same turn gets the same note (`change_whole_from` in the state is the turn's number), and an `answer` of that turn is held back (`ws_ai_holds_answer()`). It is no refused proposal and no line of the talk's work list.

## What sends "I cannot" back?
- `ws_ai_no_tool_note()`, once a request (`tool_nudged`), only while no tool was loaded and nothing is proposed: a `fail` call whatever its words, and an answer whose words say that a tool is missing or the work cannot be done (`ws_ai_says_no_tool()`).
- The words are read in Turkish and English only; the short tool and the `fail` rule hold for every language. What cannot be read or found is not such an answer.
- Not for the Studio, a flow's job, an MCP alias, the digest or an approval request: they pick their own tools.

## What does it cost?
- Measured on the built first step (`tests/workspace_ai_step_size_test.php`'s harness, 2026-12-27): 547 characters more a step, 19,155 to 19,702 for a greeting, about 3 percent.
- The whole tool in every step would add about 55,000 characters, more than twice the step itself; that is why it is not always sent whole.
- A change in words of no group takes one step more than before, the one that brings the tool.

Related: `workspace-ai-step-size.md`.
