---
name: assistant-talk-page-design
description: A page's content or design asked in the panel's or the Workspace's talk runs as the Studio's request; its card there with Apply, Open in the Studio, Dismiss, Take back
module: designer_ai_reach
---

## What is asked, and by whom?
- In a person's talk with Pinegrap AI or Claude, a change of a page's content or design ("shorten the hero's text on Home"), not its details. The page is the one tagged in the words or the one the talk is asked about; with none, the assistant asks which page.
- Only a full designer (`pg_design_ai_editor_config()` enabled). Anybody else gets "Changing a page's content this way needs the Page design permission." (`pg_design_ai_reach_refusal()`, the permission said first).

## How does it start?
- Pinegrap AI: the talk's tool `ask_page_design` (page_id, words), offered only in a talk (`ws_ai_tools()`). Claude: `POST /workspace/claude/requests/{id}/page-design`, told in the routine's instructions (`claude.php`).
- Both call `pg_design_ai_reach_start()`: `pg_design_ai_ask()` with scope Page and the talk's own line (its third argument `$line`), so no new line is written and the request runs as one over the API with no Studio open: same tools, operations, checks and allowance.
- The design request is a second `ws_ai_requests` row on the same `message_id` and `channel_id`: the talk's work list and Stop (`ws_talk_open_requests()`) reach it. The talk's request answers one short sentence; the design request's answer is the next line.

## How is the card drawn?
- `ws_talk_extras()` reads the page requests behind the answers and adds `pg_design_ai_talk_cards()`: one card a proposal, in the shape of `ws_talk_change_card()`, built by the pure `pg_design_ai_talk_card()`.
- Rows are plain lines: summary, "4 changes on Home", a details line each, "Rewrites the whole page", the server check's line, the browser's line ("Not tried in a browser"). Title "Design proposal · Home", icon `bi-palette`.
- Foot: Apply (fill), "Open in the Studio" (quiet link to `edit_system_style.php?…&ai_proposal=`), Dismiss (ghost). No Apply for design details, a palette block / library entry / bound list, or a shared component: its line says "Open the page in the Page Design Studio to apply it."
- Decided: "Applied · 11:33" with "Take back" while `pg_design_ai_revertible()`; "Dismissed"; "Taken back · 11:40"; stale reads "No longer fits the page; ask again.".

## How is it decided?
- The card's id is `design:<proposal id>` (`pg_design_ai_talk_card_id()`); `pg_assistant_talk_decide()` sends such an id to `pg_design_ai_talk_decide()`, which checks the proposal's request is of that talk, then `pg_design_ai_ws_action()` (apply, dismiss, revert): `pg_design_ai_apply_to_page()` with the person's rights. A page open in the Studio is refused with its "held" sentence.

## What was left out?
- "Apply all" counting these cards: each is decided on its own card (`ui/assistant-panel-cards-all.md`).

Related: designer-assistant-overview.md, ../workspace/assistant-talk-server.md
