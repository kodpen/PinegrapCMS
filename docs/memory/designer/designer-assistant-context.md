---
name: designer-assistant-context
description: The Studio Assistant tab's Context row (five kinds, Compress, the fold at 90 %) and the ring beside Send (Today, This month, Context), where each figure comes from (SA3)
---

## What does the Context row show?
- The tab's first row: "Context", a 4 px bar, the percentage, a chevron; amber from 80 %. Opened: Conversation, Pages read, Recipes, Tools, Instructions, "Compressed by itself at 90%", "Compress" and "New conversation" (`drawContext()`, `designer_ai.js`). Board D1 of `studio-assistant-drawing.md`.
- Conversation is the talk's told tokens (`ws_talk_context()`) against the window; the other kinds the newest card's, none if asked before the last New conversation (`listContext()`).

## Where do the figures come from?
- `pg_design_ai_context_step()` (`includes/designer_ai_context.php`) runs in `ws_ai_save()` each time Pinegrap AI's conversation is kept: it measures `ai_state.messages` by kind and writes `context` (kinds in tokens, window, summarised) into the request's work file (`designer-assistant-work-list.md`). No table or column.
- Four characters a token. Kinds (`pg_design_ai_context_measure()`): the first person message (the brief with the page) and read tools' answers are Pages read, but for the brief's `conversation` block, which is Conversation (`assistant-page-conversation.md`); guide or recipe tools' answers are Recipes.
- Tools: the definitions a step is sent (`ws_ai_tools_offered()`, `tools_tokens` in the state, counted again when `load_tools` brought more) and the calls' arguments. The system text is Instructions; the rest is Conversation.
- Windows: Pinegrap AI 131,072, Claude 200,000 tokens. Claude's Context is its brief and the person's words, written when it takes the brief (`pg_design_ai_context_brief()` in `ws_ai_briefing()`); its conversation block counts as Conversation too.
- The request card carries `context` (`pg_design_ai_context_view()`: percent, tone, kinds, summarised) and `compressible`.

## How does the fold work?
- At 90 % of the window, or after Compress, `pg_design_ai_context_fold()` keeps the system prompt, the brief and the newest 2 rounds, and puts the work's list in one data block for the folded rounds. The card then shows "Older steps were summarised" over its list.
- Compress (`ai_compress`): the newest card's fold (Pinegrap AI, the asker: a running request at its next save, a stopped one keeps its last 6 transcript entries for "Go on") and the talk's mark (`ws_talk_compress()`).
- `ai_compress` stands in the panel's list of assistant subs (`includes/panel/designer.php`) and the page cache's clean list (#14966).

## What does the ring show?
- A 20 px ring beside Send; its popover says which one fills it, holds Today, This month, Context and Conversation (against the size at which it is shortened), and "This month is the daily allowance times the days of the month, and counts this site only." Board D2.
- Today: `pg_ai_quota_view()` (`workspace/workspace-ai-token-counter.md`). This month: the daily limit times the month's days, used = this site's `ws_ai_requests` tokens of agent `ai` since the 1st (`pg_design_ai_month_view()`, `pg_design_ai_usage()`). With no daily limit the rows show token figures, no bar and no percentage.
- The ring is the highest of the three; red when Today or This month is used up. With Claude chosen it is Context alone.
- `ai_state`, `ai_compress` and an ended request's `ai_status` carry `usage`. Both first loads (`load()` and `boot()`) keep it: `boot()` once loaded without it, and the tab then drew no allowance.

## What is refused?
- With Today used up, `pg_design_ai_ask()` refuses Pinegrap AI: "Today’s allowance is used up. It starts again at 00:00. What was done so far is kept: write “Go on” then." (the time from the kept reset). Board D3.

## Where are the tests?
- `tests/designer_ai_context_test.php`: tokens, kinds, the view, the fold, the month, the refusal's test.

Related: docs/memory/designer/designer-assistant-tab.md, docs/memory/designer/designer-assistant-work-list.md, docs/memory/designer/designer-assistant-overview.md
