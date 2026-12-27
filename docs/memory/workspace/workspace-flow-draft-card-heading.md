---
name: workspace-flow-draft-card-heading
description: How a message's flow draft cards are headed (PR #14309): Flows Pinegrap AI, Claude or a model assistant (by name) drafts, the flow icon, the waiting line others read; older scheduled cards keep theirs
---

## How is a message of flow draft cards headed?
- When every change of the message is a draft of type `flow`, `changesNode()` in workspace.js heads it "Flows Pinegrap AI drafts" (`fd_drafts_ai`), "Flows Claude drafts" (`fd_drafts_claude`) or, for a model assistant, "Flows <name> drafts" (`fd_drafts_named`): `proposerText()`, `workspace-proposer-name.md`. An application's proposal keeps "Changes <application> proposes" (`proposal_changes`).
- Each flow card's head shows `bi-diagram-3`, the flow icon, while it waits.
- Before PR #14309 every draft message was headed "Scheduled actions Pinegrap AI drafts" (`ai_scheduled`) with an alarm icon, Claude's flows too, a leftover of the scheduled action form retired in R4.

## What do others read under a waiting flow card?
- "Waiting for X, who asked for it, to open it as a flow and publish it" (`fd_waiting`); only the person who asked opens it (`workspace-flow-draft-proposals.md`).
- An older card of record_type `scheduled` keeps `ai_scheduled` and `sa_draft_waiting` ("Scheduled once X…").

## Where are the texts?
- `ws_flow_draft_js_strings()` (includes/workspace/flow_draft.php), merged into the workspace script's texts by `ws_screen_config()`.

## Tests
- tests/workspace_flow_draft_test.php (`test_ws_flow_draft_card_heading`).
