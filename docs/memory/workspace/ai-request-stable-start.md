---
name: ai-request-stable-start
description: The order of an assistant request's system text and first message so two requests of one talk start with the same bytes for the providers' prompt cache
---

## Why is the order fixed?
- A provider's prompt cache serves only an unchanged start of a request (OpenAI and Gemini by themselves, Anthropic up to its marks). The system text began with "Now: <date, time>", so no two requests of a talk shared even their first line.

## What is the system text now?
- `ws_ai_system_prompt()` takes `ws_ai_briefing_head($asker, 'ai', '', false)` (#15639): who it is and who asked, no "Now:" line. Within one talk (one asker, one channel) the system text is the same byte for byte; it holds no word of the request. The tools are the same for requests whose words call for the same tool groups (`workspace-ai-step-size.md`).

## What order does the first message keep?
- `ws_ai_briefing_order()` (pure, `includes/workspace/ai.php`) joins four sections of `ws_ai_briefing()`'s channel and talk branch:
- standing: the discussion's message and its lines, "People in the workspace", in a channel the memory (its latest messages change anyway, so nothing cached is lost behind it);
- told: the talk so far (`ws_talk_told_parts()`) or the channel's latest messages, both growing at their end;
- changing: in a talk the memory (#21733: after the turns, so a changed record costs itself and no turn the provider has cached), who is present now (`ws_ai_briefing_people_parts()`, statuses and local times) and `ws_ai_moment_line()`;
- request: the message replied to, the request and what goes with it (voice line, files, item, approval, answered question). `ws_ai_start()` then adds "Answer in …".
- The Studio's first message opens with the memory, before the page. The note and task branches put the memory, then the moment line just before their request lines.

## And Claude's brief?
- Its text is the head and the parts; the head keeps "Now:" only where no part told the moment (`$moment_told`), so it is said once. Claude's daily summary (`ws_claude_summary_brief_parts()`, `claude.php`) goes through `ws_ai_briefing_order()`: people and channel memory, the channel's lines, the moment, the instruction.

## And the other callers?
- Built by #15673. The Studio's Assistant: the system text names no person, page or element (`pg_design_ai_page_prompt_lines()`, `pg_design_ai_site_prompt_lines()`); `pg_design_ai_asked_line()` says them in the first message, after the page and before "The request:". One system text per kind (element, page, whole site) and framework.
- A flow's "Complete with an assistant" job: `ws_assist_system_prompt()` has no "Now:" and no count of changes; `ws_assist_cap_line()` ("At most N changes may still be proposed.") ends the first message, so every turn of a list starts the same. Its review (`assist_second.php`): no "Now:" in the system text, the moment ends the first message.
- Still with the moment in their head: digest, agent preambles, MCP ask, Claude's page brief.
- The Studio's Assistant and a flow's jobs run in `ws_ai_step()` and call the model through `ws_ai_http()`, so a model assistant on Anthropic gets the cache marks (`anthropic-cache-marks.md`). Tested in `tests/ai_prompt_cache_callers_test.php`.

## How is it tested?
- `tests/ai_prompt_stable_start_test.php`: two requests of one talk (a turn more, someone else present, a later moment, a new request) share the system text and the first message up to the end of the turns told before.
