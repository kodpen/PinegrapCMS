---
name: assistant-talk-panel-states
description: Plan assistant-talk, step AT4 in detail, part 2: the panel Assistant's states in words, where its code lives, what must not be skipped, the screen check
priority: 6
---

## Which states, in which words?
- Reading: the look's loading line. Empty (board I): the assistant's picture, "What shall we look at?" and "Ask about this screen, a record or your site. Only you see the talk; it goes on in the panel, the Studio, the Artifact Canvas and the Workspace."
- Waiting: a line with the spinner and "Working…" under the person's words; late and failed: the card's two sentences (`pg_dashboard_v2_ai_chat()`), failed with "Try again".
- Nobody to ask: "No assistant is switched on." and no box.

## Where is the code?
- `assets/js/pg_assistant_talk.js` (`window.pgAssistantTalk.mount(el, data, opts)`: draws head, talk and box for any holder, returns `{focus, pause, resume}`) and `pg_assistant_panel.js` (the column, the toggle, the state action), one bundle a page; `includes/fn/assistant_panel.php` for the column's markup and the actions `assistant_talk_open`, `assistant_talk_send`, `assistant_talk_sync`, `assistant_talk_stop`.
- The actions call the talk module (AT1 to AT3) and nothing else reads the rows.

## What must not be skipped?
- The query count of one list screen before and after, shut and open (`assistant-talk-rules.md`).
- At 1280 px with the column open, the Orders list, the Products list and the dashboard: a wide table scrolls inside its own holder, the page never sideways.
- Focus: opening puts it in the field; Escape closes the covering forms only, never the docked column; closing gives it back to the button. The talk is a `log` region; a new answer is announced once.
- An answer that comes while the column is shut raises the bell's line once, with the place "Assistant"; with it open, no inbox line, bell or push (`assistant-talk-store.md`). AT2 left this here; AT4b builds it.
- The process that writes an answer cannot read a session. Open is therefore also written to a small store a person, as `pg_panel_ask_notice_store()` keeps its own: `assistant_panel_state` writes it, every sync of an open column refreshes it, and one not refreshed lately counts as shut. No table or column.
- The bell, Ctrl+Q, the search and the quick note work as before (`tests/bell_drawer_test.php`, `tests/panel_header_phone_test.php`).
- `tests/assistant_panel_test.php`: when it is drawn, the open state printed by the header, each action's gate, the place built on the server.
- The drawer is no longer opened by anything (AT4a); its code leaves in AT13. `ui/assistant-panel.md` is written by AT4a and completed by AT4b.

## Screen check?
- Light and dark: 1920 docked on a list; 1280 docked; 1024 lying over; 390 covering; the empty talk; a talk with a folded row (AT4b); waiting; failed; nobody to ask.
