---
name: assistant-context-figure
description: The Context figure of a talk: what the next step sends against the assistant's window, the conversation's own limit beside it, why it is an estimate, what the ring names, what it costs
---

## What does Context measure?
- What the next step sends, in tokens, against the assistant's window (`ws_talk_window()`: Pinegrap AI and a model assistant 131,072, Claude 200,000): Conversation, This screen, Tools and Instructions. At least 1 % once anything is told, 0 % before the first line.
- The size at which older turns are shortened (`limit`) is measured against the conversation alone, the only thing it shortens (`told`, in percent): Compress and `/autocompact` move that figure.
- `ws_talk_context()` in `assistant_talk_told.php`; what goes beside the conversation in `assistant_talk_context.php` (`ws_talk_context_sent()`), loaded there and by nothing else.

## What are Tools and Instructions?
- Tools: the definitions a step is sent (`ws_ai_tools_offered()`): those of no group, those the newest question's words call for, `load_tools`. Never the whole of `ws_ai_tools()`.
- "Change the price of the product" is sent about 20,800 tokens of tools, "hello" about 2,500: the figure follows the words, so it may rise and fall from line to line.
- Instructions: the system text (`ws_ai_system_prompt()`). What the first message adds round the conversation (the people, the sections, about 750 tokens) is not counted.
- Claude: both 0, its tools and instructions are its own.

## Why an estimate and not the provider's count?
- No count of one step is kept: `ws_ai_requests.tokens_in` adds up every call of a request (`ws_ai_usage_add()`), so an answer of five calls reads five times its context; `ai_state` is emptied at the answer.
- Four characters a token, as everywhere in the talk.
- The tools given only to ask for a permission the application lacks are left out: 20 to 34 tokens, and finding them loads the whole API into the panel request (8 MB and 40 ms without OPcache).

## What does it cost?
- Sandbox, 2026-12-26: `assistant_talk_open` 138 queries and `_sync` 82 (135 and 78 before), the same time and memory; none a line. The tool list is drawn once, not at all with no turn told, for Claude or for the Studio's tab.

## What does the ring say?
- The fullest of Context, Today and This month; one used up comes first and is red; one without a limit never fills it. The popover's first line and the ring's title name it: "The ring shows the fullest: Today 30%". `pgAssistantContext.ring()`, and `ringOf()` of `designer_ai.js`: one test holds both to the same cases.

## What was the symptom?
- After New conversation and one short line the ring was amber and full (100 % on a sandbox): every tool the site could offer (40,666 tokens) stood against the 32,768 at which the conversation is shortened. The earlier conversation was never told. The Studio's tab counted every tool too: 31 %, now 7 %.
- The More button read "{n} more": the talk's words and the Context's were merged with one key `more` in both. The Context's is `more_actions`; the test holds that no key has two texts.

## Where is it tested?
- `tests/assistant_context_figure_test.php`.

Related: docs/memory/workspace/assistant-talk-told.md, docs/memory/ui/assistant-panel-context.md, docs/memory/designer/designer-assistant-context.md
