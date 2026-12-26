---
name: workspace-flows-shares-hunt
description: Bug hunt of flow shares (flow_shares.php, 2026-12-19): what was read clean, the demoted owner's leftover shares fixed, what is left open
---

## What was read?
- `includes/workspace/flow_shares.php` whole; how `ws_flow_access()` (flows.php), the panel actions (actions.php), the API share routes (api_flows.php), the Share dialog (workspace_flow.js) and `flow_member.php` use it. Tests `tests/workspace_flow_shares_test.php`.

## What was fixed?
- A flow shared while its owner was on the staff kept its shares once the owner became a role-3 member. A staff colleague shared at edit still changed the draft, others still saw it, and the owner could not see the shares to take them back: the dialog hides Share on a member's own flow.
- Now `ws_flow_share_reach()` gives nothing when pure `ws_flow_share_reach_holds()` says no (owner kind `member`). `ws_flow_shares_list()` then shows every share with `effective_level` ''. The rows stay and count again if the owner returns to the staff. The owner kind is read once a request per owner (`ws_flow_share_owner_kind()`), and anew at each step of an assistant's request (`request-steps-status-sharer.md`).

## What was read clean?
- Levels: the highest wins, a binned flow and site members get nothing, edit only while staff. A channel share needs a public or private channel the person reads now; the memo is keyed by the membership generation, so a removal in the same request is seen.
- Managing: only the owner with edit access. An editor share cannot share, raise itself or remove a share (403). Sharing with the owner is refused, so there is no bell to oneself. The bell rings only for a new person share; its sentence is stored text, escaped where the bell draws it.
- Input: the callers cast `target_id` to int; an unknown kind or level, an id of 0 or less, a channel above view, a colleague outside the team and a channel the owner does not read are all refused. The same level writes nothing; a duplicate key from two requests at once changes the level of the row already there.
- Cache: set and remove forget the flow's rows; remove reads the row from the database.
- List: a deleted person is named "Former member" and a deleted channel is shown nameless to the owner. Both show "no longer reaches" and can be removed.

## What is left open?
- A flow whose owner left the team keeps its shares. Nobody manages them until a Manager or above takes the flow over (`flow-owner-takeover.md`). Runs stop at each box (`ws_flow_builder()`).
- `ws_flows_nav_visible()` (flows.php) still counts a demoted owner's shares, so the Flows entry may show over an empty list.
- In the duplicate-key race, the second request writes a "share was changed" Site Log line even when the level is the same.
