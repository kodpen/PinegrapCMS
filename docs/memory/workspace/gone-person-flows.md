---
name: gone-person-flows
description: A deleted account's live flows are paused and its waiting scheduled messages and actions cancelled at the deletion; who is told, the sentence, the Flows list's "The owner's account was deleted"
module: user_write, site_push
---

## What happens at the deletion?
- `pg_user_delete()` and a personal data erasure call `ws_gone_flows_user_deleted()` (`includes/workspace/gone_flows.php`) before the user row goes. Decision: `workflow/decisions-made-product-291.md`.
- Live flows are paused by `ws_flow_pause_write()`, which Pause (`ws_flow_pause()`) uses too: state, anchor, Site Log line, `workspace.flow.changed`. They pass to nobody by themselves; a Manager or above may take one over (`flow-owner-takeover.md`). Drafts and flows paused before stay as they are.
- An open run is not cancelled: the next box that acts for the owner fails ("The owner of the flow is no longer on the staff, …"); a wait or an end does not.
- Scheduled messages and actions with status active or paused become `cancelled` (`ws_gone_scheduled_cancel()`); the row's claim is let go and its waiting starts dropped, so nothing is written to the deleted account. A paused one counts too: resumed, it would only fail. A flow's own row (`flow_id > 0`) goes with its flow.
- Before, a message failed at its hour and a flow did not start, and nobody was told.
- A disabled account is not changed: `flow-disabled-owner-hunt.md`, `scheduled-disabled-creator.md`.

## Who is told?
- Manager and above who can open the Workspace (`ws_gone_flows_manager()`, architect 2026-12-23), but not the one who deletes: inbox kind `flows_stopped`, one line per account, the sentence in `ws_scheduled_notices`, the link to the Flows list. It counts on the Flows cell, is read when the list opens, and shows with the Workspace off while flows run.
- The one who deletes reads the same sentence on the Users list, after Edit User's Delete and Delete Selected (one per account). `pg_user_delete()` returns it as plain text; the caller escapes it.
- "The account of {name} was deleted. Flows taken out of use: 2. Scheduled messages and actions cancelled: 3." A part that is 0 is left out; nothing closed, nothing said. An erasure uses the replaced name.
- The people are read for each account, not from `ws_team_members()`: its list is kept for the request, and Delete Selected would tell an account it had just deleted.

## What does the Flows list say?
- "The owner's account was deleted" under the flow's name (`owner_state` of `ws_flow_list`, `ws_flow_owners_gone()`), to whoever reaches the flow; an owner disabled or out of the team reads "Its owner is no longer on the team".
- The same managers also see every other live or paused flow of an owner who is gone (`ws_flows_gone_rows()`) as a row that does not open: name, state, the sentence, "Take over". `ws_flow_access()` gives them nothing, so rank still opens no flow. The API lists no such row.
- Delete (`ws_flow_gone_bin()`, asked again on the server) stands on a deleted account's paused flow alone, also on one shared with them: any other owner may come back. A flow whose owner is there is a row for its owner and its shares only.

## What else goes with the account?
- Its site notifications (`pg_site_push_forget_user()`: queue rows and waits too) and its watched items. Kept: bookings, orders, subscriptions, consent log, chats and prototype comments. A prototype comment with user 0 reads as a visitor's, so its number is not cleared.

Tests: `tests/workspace_gone_flows_test.php`.

Related: docs/memory/workspace/gone-person-work.md, docs/memory/workspace/channel-gone-person.md
