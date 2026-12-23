---
name: assistant-panel-cards
description: Under an answer in the panel's Assistant: the request's work list ("3 steps"), a proposal's card (Apply, Compare, Dismiss, Undo), the link buttons; the writing box's assistant picker
module: assistant_panel
---

## What stands under an answer?
- Built on the server by `ws_talk_extras()` (`includes/workspace/assistant_talk_cards.php`), called from `ws_talk_view_lines()` for `assistant_talk_open` and `_sync`; drawn by `pgAssistantCards.under()` (`assets/js/pg_assistant_cards.js`, bundled after the talk). The dashboard card's newest line reads none (`ws_talk_last_line()` passes `false`).
- Each answer line carries `steps`, `cards` and `links`. The request is found by `ws_ai_requests.reply_message_id` (one query for the page of lines).

## What is the work list?
- One row a Pinegrap AI tool call of a request asked in a talk: `ws_talk_work_tool()` after each call in `ws_ai_step()`, kept in `data/assistant_talk/request-<id>.json` (at most `WS_TALK_WORK_LINES` 40, no table or column, not swept yet). Words by `ws_talk_work_label()`, a check or an x.
- While the request runs, `_open` and `_sync` send `work` (the newest open request's rows), drawn open above the "Working…" line. Under the answer they fold into "3 steps" that opens them.
- Claude works over the API, which names no request: its answers have no list.

## What is a proposal's card?
- One a `ws_ai_changes` row of the answer (the payload's `changes`, `ws_changes_map()`), shaped by `ws_talk_change_card()`: record kind's icon, "New record · Product: Ceramic mug" or the record's tag, at most `WS_TALK_CARD_ROWS` (6) rows and "2 more", the warning, then "Apply" (fill), "Compare" (quiet), "Dismiss" (ghost, right); the foot wraps.
- `api.php assistant_talk_decide` (apply, dismiss, undo, open, step) refuses a change not proposed in the person's own talk, then calls the Workspace's own actions (`ws_talk_decide_actions()`) through `ws_handle_action()`: the person decides with their rights; no second road writes a change. It answers the card as it stands after.
- Decided: one quiet line "Applied · 15:24" ("Undo" only where `can_undo`: an agent's or job's change in its undo time), "Dismissed", "Undone · …" or the failure; no buttons left.
- "Compare" (an update or delete whose values the reader sees) opens "Before and after": Field, Before, After. A card that holds a list opens "All rows" (`assistant-panel-cards-rows.md`).
- Bulk change, MCP call: `assistant-panel-cards-bulk-mcp.md`.
- A scheduled or flow draft: `assistant-panel-flow-draft-card.md`. "Decide it in the Workspace." is left only for a scheduled or flow entry that is not a draft.

## What are the link buttons?
- `ws_talk_link_buttons()`: first the panel screens of the reports the request read (`ws_talk_report_screens()`: visitors, traffic, top content, page clicks open `visitors.php`; the others their own), then the reader's screens the answer links (`workspace/assistant-screen-links.md`), then the records the answer tags that resolve for the reader with an address (`ws_refs_resolve()`: known, not gone); people, groups, applications and messages give none. Each target once, at most 4, same tab.
- Any other web address in the answer is never a button.

## How does the picker work?
- With two assistants the writing box's picture and name is a button (`aria-haspopup="listbox"`) that opens a `listbox` upward: picture, name, "Last line 15:06" (`pg_assistant_panel_lasts()`, one query, only on `_open`), a check on the chosen; arrows, Home, End, Enter, Escape (taken there, so the column stays). With one assistant there is no caret.
- Choosing another calls `assistant_panel_state` with `assistant`, kept in `$_SESSION['pg_assistant_panel_assistant']` (`pg_assistant_panel_choose()`), and reads that talk; `_open` without an assistant opens the kept one (`pg_assistant_panel_chosen()`).

## Tests?
- `tests/assistant_panel_cards_test.php`.

Related: docs/memory/ui/assistant-panel-flow-draft-card.md, docs/memory/ui/assistant-panel.md, docs/memory/ui/assistant-panel-talk.md, docs/memory/ui/assistant-panel-cards-all.md
