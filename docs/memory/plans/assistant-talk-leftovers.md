---
name: assistant-talk-leftovers
description: Plan assistant-talk, steps AT12 and AT13 in detail: the dashboard card asks into the talk; the drawer and the channel talk's code go, plan panel-ask-assistant's memory is rewritten
priority: 6
---

## AT12: what changes on the dashboard's card?
- Sheet 4, board E (`assistant-talk-drawing.md`). The Assistant card (`ui/dashboard-v2-ai-card.md`, `cards/ai.php`, `pg_dash_cards_assistant.js`) keeps its daily digest, its proposals and "give Claude a job" as they are.
- "Chat with an assistant" becomes one line: the field "Ask the assistant" with Send. Send writes the line into the person's talk with the place `dashboard` and opens the docked panel (AT4) on it; the answer is read there, not in the card.
- Under the field: the talk's last line, cut to 80 characters with its time ("Pinegrap AI · 15:24 · This week has 1,284 visits…"), and the link "Open the talk". With no talk yet, neither.
- The card's own talk, its picker and its note naming a channel go. With the right off (AT10) the field is not drawn.
- The card polls nothing: the last line is read with the card's own load.

## AT12: what must not be skipped?
- `tests/dashboard_v2_ai_test.php` follows the card; the digest's tests pass unchanged.
- `ui/dashboard-v2-ai-card.md` is corrected; `ui/dashboard-v2-ai-chat-keep.md` is deleted with what it describes.
- Screen check, light and dark at 1440 and 390 px: the card with and without a talk; Send opening the panel; the right off.

## AT13: what goes?
- Search first, each name under `pinegrap/` and `tests/`: `ask_assistant`, `pg_ask_drawer`, `pg_ask_talk`, `pgAskTalk`, `pg_dashboard_v2_ai_chat`, `pg_panel_ask_`, `pg_ask_notice_`, `pg-ask-`.
- The drawer `dialog#ask_assistant` (`pg_panel_ask_drawer()`), `assets/js/pg_ask_drawer.js`, `assets/js/pg_ask_talk.js`, the action `ask_assistant_open`, the notice "Got it" and its browser key, the chat's browser key (`pg_dashboard_v2_ai_chat_store()`), the section "Ask the assistant" of `backend.src.css`, the bundle's entry in `pg_js_bundles()`.
- What the docked panel still uses stays and moves into `includes/fn/assistant_panel.php` under names without "ask": the button, when it is shown, the record's and the screen's names for the about line.
- A table, column or row only 2026.11.0 added for what goes leaves the step that adds it (`release/released-vs-open-version.md`); the architect sees the list.
- A deleted file joins the Cleanup tool's retired files (`platform/clean-up-tool-file-list.md`), so an upgraded site loses it.
- A test that read a deleted file moves to what took its job, or goes with the behaviour.

## AT13: which memory is rewritten?
- `ui/panel-ask-drawer.md`, `ui/panel-ask-top-bar.md`, `ui/panel-ask-record.md`, `ui/panel-ask-view.md`: what still holds moves into `ui/assistant-panel.md` (AT4) and its neighbours; the four are deleted. `ui/panel-top-bar-phone.md` and `api/agent-guide-panel.md` are corrected.
- "What leaves the screen?" of `plans/panel-ask-assistant-rules.md` moves into `ui/assistant-panel.md` word for word.
- Plan `panel-ask-assistant`'s files are deleted (`panel-ask-assistant.md`, `-pa1`, `-pa2`, `-pa3`, `-pa4-pa5`, `-rules`): this step is that plan's close-out. `workflow/decisions-made-product-201.md` and `-230.md` keep their words; the lines naming that plan's file name `ui/assistant-panel.md`.

## AT13: what must not be skipped?
- If issue #15431 (the drawer's tall picker) is still open, the PR body carries `Fixes #15431`.
- `php tools/check_lang.php`, `check_look.php` and `check_bs6.php --strict` pass; `php tools/memory_index.php --files` on the memory touched.
- The PR holds the deletions, the moved functions and the tests, and says in its body that the size guard counts deleted lines.
- Screen check: the panel's Assistant and the dashboard's card on a sandbox after the deletion, at 1440 and 390 px.

## What is left for the close-out?
- Plan `assistant-capabilities`' last step, AC8, closes both plans: the overview file, the `[NEW]` line, the drawings out of the repository, both plans' files deleted.
