---
name: bug-hunt-areas-flow-draft
description: Bug hunt of the flow draft card (2026-12-08, PR #14309): a flow an application or Claude proposes in a channel (slug flow-draft); five fixes, what read clean, what is left
---

## Which area was it?
- The flow draft card: `includes/workspace/flow_draft.php` (the proposal's shape and check, the card entry, opening it, the card's picture and read-only canvas) and its JavaScript in `assets/js/workspace.js` (`flowWindow()`, `flowCardOpen()`, `flowCardBox()`, `flowWindowDraw()`, the card in `changesNode()`). `flows.php`, `api_flows.php` read only. PR #14309.

## What was fixed?
- A proposed flow lost its frames and leave events: `ws_flow_draft_proposal_input()` took only nodes, edges and notes, though `data` is the flow as POST /workspace/flows takes it. Now all five parts; a template beside frames or leave is refused as beside boxes.
- `channel_id` sent as a list, an object, `true` or a word became channel 1 (or none): it is refused with 422 unless an integer or digits.
- Opening one card twice (a double click across a sync, two tabs) saved two draft flows: `ws_flow_draft_open()` holds `GET_LOCK` per card (`ws_flow_draft_open_lock()`) and reads the card under it (`ws_flow_draft_open_held()`).
- A draft changing a flow with more than 12 changes said "and N more boxes", and that line was hidden beside the picture: it is `patch_more`, "and N more changes".
- Flow draft cards were headed "Scheduled actions Pinegrap AI drafts" even when Claude drafted them, with an alarm icon, and others read "Scheduled once X…": now "Flows Pinegrap AI drafts" / "Flows Claude drafts", the flow icon, and "Waiting for X, who asked for it, to open it as a flow and publish it". Older scheduled cards keep their texts.

## What was read and found clean?
- The proposal check (`ws_flow_draft_proposal_row()`): rights, template fill, home fallback, `ws_flow_save_check()`; Claude's refusal of an unpublishable flow; the patch open with `draft_rev`.
- The card's rights (`ws_flow_draft_card_source()`), the opened graph's masking, tries in memory, thread places and sizes, the picture cache key, one open canvas at a time and its reopening after a sync.

## What is left?
- An open racing a Dismiss can still save the flow while the card ends dismissed (the dismiss route is not under the lock); the flow opens and is the person's, so nothing is lost.
- Boxes sent all in one place are laid out anew, but frames sent with them keep their places.
