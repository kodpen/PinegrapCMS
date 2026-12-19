---
name: workflow-table-shares-hunt
description: Bug hunt of workflow table shares and joined-column reach (wtable_shares.php): the self-share bell line fixed; what read clean; what was left open
---

## What did the hunt fix?
- A manager of a channel's table who shared it with themselves got a "shared a table with you" bell line from themselves. `ws_wtable_share_set()` now asks `ws_wtable_share_tells()` (pure: a new person share, not to the actor). Tests `tests/workspace_wtable_shares_hunt_test.php`.

## What read clean?
- Levels: a person's view share gives view, a channel share view whatever is stored (`ws_wtable_share_gives()`); a removed share is read again on every request; a person who left the team or is disabled reaches nothing (`viewer['member']`).
- Set and remove: CSRF (`validate_token_field()`) on the panel, team devices session only on the API; manage needed, 404 not reached, 403 view/edit; 201 new, 200 level change, the same level writes nothing; a level change passes the 200 limit; the duplicate key of two set requests at once is answered.
- `ws_wtables_reached()` and `ws_wtable_access()` agree for every scope (own, channels, shared).
- Joined columns: every reader (screen, row form, board, Excel, gallery, card in the conversation, live page, API, flows) fills lookups and rollups with its own rights; a table not read gives empty cells; conditions, sort and totals refuse them; row events carry no joined cell. Claude and Pinegrap AI clear them with `ws_wtable_joined_reach_clear()`.
- Row events: flows check the table at view with the flow owner's rights when they start and read; webhooks go only to public channels.

## What was left open?
- `ws_wtable_event_channels()` does not ask whether a person's table's owner is in the team. No write reaches such a table today (panel and API need access, flows pause, the site's `events` rule is set by no screen or route), so nothing is announced; a future site switch for row webhooks would need the check.
- A watch in a channel (`watch.php`, its own hunt) lets the watch's maker's reading of a table decide row events posted to all the channel's members.
- A flow shared with oneself (`flow_shares.php`) was not read.
