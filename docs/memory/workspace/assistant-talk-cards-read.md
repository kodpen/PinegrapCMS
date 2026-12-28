---
name: assistant-talk-cards-read
description: An assistant reads back a card it made in a talk (PP15): the card handles in the told block, Pinegrap AI's read_card, Claude's talk/cards/{handle} route, the scope
---

## Why?
- Owner (2026-12-21, `workflow/decisions-made-product-272.md`): asked to publish the article it had just written, Pinegrap AI said the text was not in the talk. A document lives only in the request's work file (`assistant-result-cards.md`); the told block gave only a card's title and first rows.

## What is a card's handle?
- `ws_ai_card_handle()` in `includes/workspace/ai_cards.php`: `c<id>` a proposal (`ws_ai_changes` row, a draft flow too); `t<id>` a proposed task (`ws_ai_drafts`); `d<request>.<n>`, `p…`, `v…`, `g…` the n-th (from 1) document, picture, video or design in the request's work file; `s<id>` a Studio proposal (`assistant-reads-drafts.md`).
- The told block (`assistant-talk-told.md`) writes it after each card's state: `Card "…" (pending) [card c12]`, and in a one-line turn. The state (`ws_talk_card_state()`, #22697) names the step of a chain and why a card did not run: "stale, step 2 of one job, not done because: …"; no reason to one who may not open the record. Work-file cards are told too now (`ws_ai_card_work_told()`): a document's first lines and length, a file's id, name and size.

## What does a read give?
- `ws_ai_card_read()`: handle, kind (change, flow, document, picture, video, design), title, state, text, rows, file (id, name, url; id 0 when none or gone).
- A proposal: every value whole beside its field's label (`WS_AI_CARD_ROW_MAX`, room for the longest value a change takes), its reason as text. A draft flow: its boxes as `ws_flow_draft_outline()` gives them, with problems. A document: its whole text (≤ 20,000). A file: as it is now, "gone" when deleted.

## Who may read which card?
- Only for an open request, as its asker, in the talk `ws_talk_read_refused()` finds (or the asker's talk from a channel where they chose Remember, `ws_talk_channel_read()`), with `ws_talk_asker_reads()`: the same gate as read_talk.
- A card only of that talk, made for its person, after its last New conversation (`ws_ai_card_in_talk()`: channel, `message_id` above `ws_channel_floor()`, `requested_by`). Anything else is "no card by that handle".
- A proposal's values and reason go with the asker's access now: of a record they no longer open the card gives its title and state (`ws_change_values_read()`, `workspace-change-asker.md`), and the told block does the same.
- For a channel's request `ws_ai_card_read_for()` leaves out what stays in the talk (`assistant-own-memory-stays.md`).

## Where is it offered?
- Pinegrap AI: tool `read_card` (handle, from), offered wherever `read_talk` is (`ws_ai_tools()`), in `ws_ai_tool_names()`. A card longer than one tool answer (`WS_AI_ANSWER_MAX`, `ai-read-file.md`) comes in parts (`ws_ai_card_answer()`): `part`, its text and rows as one text, and `next_from`, which the next call gives as `from`. Before, the end of a long document was cut off in silence.
- Claude: `GET /workspace/claude/requests/{id}/talk/cards/{handle}` (`ws_api_claude_talk_card()`, Claude's key only, not MCP, not the asker's session); 404 outside the talk or no such card, 409 once closed. The brief names it beside the talk route.
- PP1's register (`ai_parity.php`) lists both in the `talk` family (PP18).

## Tests?
- `tests/workspace_ai_cards_test.php`.
