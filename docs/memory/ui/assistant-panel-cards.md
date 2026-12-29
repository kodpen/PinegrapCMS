---
name: assistant-panel-cards
description: Under an answer in the panel's Assistant: the request's work list ("3 steps"), a proposal's card (Apply, Compare, Dismiss, Undo), the link buttons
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
- One a `ws_ai_changes` row of the answer (the payload's `changes`, `ws_changes_map()`), shaped by `ws_talk_change_card()`: record kind's icon, "New record · Product: Ceramic mug" or the record's tag, one sentence on what a yes does, at most `WS_TALK_CARD_ROWS` (6) rows and "2 more", then "Apply" (fill), "Compare" (quiet), "Dismiss" (ghost, right). Laid out by the one builder (`workspace/assistant-asking-cards.md`).
- `api.php assistant_talk_decide` (apply, dismiss, undo, open, step) refuses a change not proposed in the person's own talk, then calls the Workspace's own actions (`ws_talk_decide_actions()`) through `ws_handle_action()`: the person decides with their rights; no second road writes a change. It answers the card as it stands after.
- Decided: one quiet line "Applied by Zehra · 15:24" with an arrow that opens the card to read ("Undo" only where `can_undo`: an agent's or job's change, or an e-mail's state, in its undo time), "Dismissed by …", "Undone by …" or the failure; no yes or no left.
- "Compare" (an update or delete whose values the reader sees, a new record with a value cut on the card) opens "Before and after": the whole values with what differs marked, asked of the server (`workspace/assistant-card-difference.md`); a new record has one column. A card that holds a list opens "All rows" (`assistant-panel-cards-rows.md`).
- Bulk change, MCP call: `assistant-panel-cards-bulk-mcp.md`.
- A scheduled or flow draft: `assistant-panel-flow-draft-card.md`. "Decide it in the Workspace." is left only for a scheduled or flow entry that is not a draft.

## What are the link buttons?
- `ws_talk_link_buttons()`: first the panel screens of the reports the request read (`ws_talk_report_screens()`: visitors, traffic, top content, page clicks open `visitors.php`; the others their own), then the reader's screens the answer links (`workspace/assistant-screen-links.md`), then the records the answer tags that resolve for the reader with an address (`ws_refs_resolve()`: known, not gone); people, groups, applications and messages give none. Each target once, at most 4, same tab.
- A report's button opens its screen on the days that were read (`ws_talk_report_link()`, #22697): before, only the page report did, and "last month's VAT" opened this month. The Search Console and not found screens take no days.
- Any other web address in the answer is never a button.

## Tests?
- `tests/assistant_panel_cards_test.php`.

Related: docs/memory/ui/assistant-panel-picker.md, docs/memory/ui/assistant-panel-flow-draft-card.md, docs/memory/ui/assistant-panel.md, docs/memory/ui/assistant-panel-talk.md, ui/assistant-panel-cards-all.md
