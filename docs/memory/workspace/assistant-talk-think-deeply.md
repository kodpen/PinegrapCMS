---
name: assistant-talk-think-deeply
description: "Think deeply", the icon toggle in a talk's writing box: where the mark is kept, the X-Pinegrap-Think header for Pinegrap AI, the brief line for Claude and an app agent, the foot "Thought deeply"
module: assistant_panel
---

## What is it?
- Owner (2026-12-21, `workflow/decisions-made-product-274.md`): a toggle "Think deeply" in the writing box; Pinegrap AI answers such a line with the same model, thinking on. Step PP19: #17333 (the toggle, Pinegrap AI), PP19b (Claude and app agents).
- An icon toggle (`pg-icon-button pg-icon-button-sm`, `aria-pressed`, a lightbulb) between "+" and the assistant picker, drawn by `pg_assistant_talk.js` only where `opts.here` is `panel` or `opts.place` is `workspace`; the Studio's and the Artifact Canvas's tabs have none.
- Off by default; kept for that assistant's talk until pressed again (the browser's storage, key `pg_assistant_think_<key>`), across a send and a reload. Its tip: the answer takes longer and uses more of the day's allowance.

## Where does the mark go?
- A line sent while it is on carries `think: 1` to `assistant_talk_send` / `_attach`. `ws_talk_think_keep()` (`includes/workspace/assistant_talk_think.php`) writes `think: 1` into the line's queued requests' work file (`data/assistant_talk/request-<id>.json`), beside `screen_view` and `canvas_asked`. No column.
- Kept only when `ws_talk_think_offered($key)`: `ai`, `claude`, and a model assistant whose provider's row names a setting; a mark sent for another key is dropped.
- All the asker's queued requests of that line get it, an app agent's (`agent:<id>`, tagged in the line) too.

## How does Pinegrap AI get it?
- `ws_ai_kick()` sets `ws_ai_thinking(ws_talk_think_of($row))` around one `ws_ai_step()` and clears it after; while it is set, `ws_ai_http()` adds `X-Pinegrap-Think: deep` to each `/chat/completions` call to the gateway (beside `X-Pinegrap-Site` and `-Version`). The gateway turns thinking on and keeps Haiku 5.5; it is changed outside this repository.
- A header, not a body field: a gateway that does not know it yet ignores it, so a site updated first loses nothing.

## How do Claude and an app agent get it?
- No header to carry it, so their brief says it: `ws_talk_think_told($on)` gives one line, "The person asked for deep thought (…): take the time to think the request through, weigh the ways to do it and check your answer…".
- Claude: `ws_talk_told_parts()` (`assistant_talk_told.php`) adds it when `$claude`, after the talk-tools line; it reaches Claude through `GET /workspace/claude/requests/{id}/brief`. Pinegrap AI's brief does not get the line: it has the header.
- An app agent: `ws_agent_brief()` (`agent_queue.php`) adds it after the request block, never for a wake.
- The toggle is enabled for Claude's talk (`pg_assistant_panel_assistants()` sends `think`, by `ws_talk_think_offered()`).

## What about model assistants?
- Their call carries the fields of the mark `think` of their provider's row (`model-provider-marks.md`) and `WS_MODEL_THINK_ROOM` (8000) more `max_tokens`. No model's name is looked at.
- A provider whose row names none: the toggle is disabled, its tip "This assistant's provider names no setting for deep thought, so it cannot be asked for here."
- A model that refuses the setting (400) is asked once more without it; that answer loses the mark, so it does not say "Thought deeply" (`ws_talk_think_drop()`).

## What does the answer show?
- `ws_talk_view_lines()` calls `ws_talk_think_marks()`: one query by `reply_message_id` for the page's answers, whichever assistant or agent answered; an answer whose request carried the mark gets `thought`, drawn as the foot "Thought deeply" (`.pg-assistant-thought`) under its words.

Tests: `tests/assistant_talk_think_test.php`. Related: ui/assistant-writing-box.md, workspace/assistant-talk-ask.md
