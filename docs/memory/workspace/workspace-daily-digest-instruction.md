---
name: workspace-daily-digest-instruction
description: What Pinegrap AI's daily digest run is told (DG1): the sheet as a data block, five lines of what needs somebody and why, the reading tools left (no list_mail, no read_report)
---

## What is it told?
- `ws_digest_ai_start()` first refuses, before any token is spent, a request the setting no longer wants or nobody may post (`ws_digest_ai_start_refusal()`, `workspace-daily-digest-hunt.md`). Then: its own system prompt (`ws_digest_ai_system_prompt()`, with `pg_ai_prompt_rules('assistant')`) and `ws_digest_ai_instruction($sheet, $language)`; no channel's words.
- The instruction (DG1, `workflow/decisions-made-product-275.md`) carries the sheet as a data block and the rules: at most 5 lines (`WS_DIGEST_AI_LINES`), those that matter most; rows of one event make one line; a line says what waits and how long, what changed and why, what comes, or what broke and why, and ends with what to do.
- Never a line that only counts, a zero or "nothing new"; a number only inside a sentence giving its meaning against the usual; a row's record may be opened for the reason.
- The rules are written once, in `ws_digest_ai_ask_lines()` and `ws_digest_ai_rule_lines()`; Claude's brief is made of the same lines (`workspace-claude-daily-summary-brief.md`).
- Kept: text only, no mention, no proposal, no customer's name or address, no mail's words; the panel's language.
- No topic the asker may read (`ws_digest_sheet_topics()`): the request fails with "None of the digest's topics can be read for the person who switched it on."


## Which tools may it call?
- `ws_digest_ai_tool_names()`: answer, fail, search_records, read_record, read_task, read_flow, read_flow_runs; `list_mail`, `read_report`, `list_waiting` left at DG1 (the sheet counts). `ws_ai_tools()` narrows its list with `ws_digest_ai_tools()`; `ws_ai_tool_run()` refuses any other name, a tool call written as text too. Never `read_mail_conversation`.

## Tests
- `tests/workspace_digest_ai_test.php`: the tools, the instruction, five lines.
