---
name: bug-hunt-areas-table-shares
description: Bug hunt of Workspace table shares (wtable_shares.php, 2026-12-05): what was fixed, what read clean, what was left
---

## Which area and files?
- A workflow table shared with a person (view or edit) or a channel (view): `includes/workspace/wtable_shares.php`, its share card on `workspace_wtables.php`, the share routes of `api_wtables.php`; tests `tests/workspace_wtable_shares_test.php`.
- Hunted in PR #13674 `[iş] Bug hunt: Workspace table shares`.

## What was fixed?
- A channel's table could be shared in its own channel over the API (the share card hides that channel): the share gave nothing, and it outlived a move of the table out of the channel, so the channel's readers kept reading a person's table. Refused now as `channel_is_home` (422, field target_id), the same share a move into the channel deletes (`workspace/workflow-table-shares.md`).

## What read clean?
- Who may share and take back (manage access only), input checks, the 200-share limit and its level-change pass, the duplicate-key race on insert, the bell line and its sentence, the Site Log lines.
- The share list (nameless channel for managers, "Gives nothing now" for a person who left), `ws_wtables_reached()` scopes, the flow gate, the row webhooks' channels (public, unarchived, home first), the API's dry run and own-words gate.

## What was left?
- A share in an archived channel and a channel table's manager sharing with themselves are accepted by the server though the card offers neither: both give reach somebody already has or may have, so no fault was claimed.
