---
name: ai-request-stable-start
description: The order of an assistant request's system text and first message so two requests of one talk start with the same bytes for the providers' prompt cache
---

## Why is the order fixed?
- A provider's prompt cache serves only an unchanged start of a request (OpenAI and Gemini by themselves, Anthropic up to its marks). The system text began with "Now: <date, time>", so no two requests of a talk shared even their first line.

## What is the system text now?
- `ws_ai_system_prompt()` takes `ws_ai_briefing_head($asker, 'ai', '', false)`: who it is and who asked, no "Now:" line. Within one talk (one asker, one channel) the system text and the tools are the same byte for byte.

## What order does the first message keep?
- `ws_ai_briefing_order()` (pure, `includes/workspace/ai.php`) joins four sections of `ws_ai_briefing()`'s channel and talk branch:
- standing: the discussion's message and its lines, "People in the workspace", Claude's channel memory;
- told: the talk so far (`ws_talk_told_parts()`) or the channel's latest messages, both growing at their end;
- changing: who is present now (`ws_ai_briefing_people_parts()`, statuses and local times) and `ws_ai_moment_line()`;
- request: the message replied to, the request and what goes with it (voice line, files, item, approval, answered question). `ws_ai_start()` then adds "Answer in …".
- The note and task branches put the moment line just before their request lines.

## And Claude's brief?
- Its text is the head and the parts; the head keeps "Now:" only where no part told the moment (`$moment_told`), so it is said once. The other callers (digest, assist jobs, agent preambles, MCP ask) keep the moment in their head until they go through the same builder.

## How is it tested?
- `tests/ai_prompt_stable_start_test.php`: two requests of one talk (a turn more, someone else present, a later moment, a new request) share the system text and the first message up to the end of the turns told before.
