---
name: channel-tie-lines
description: The lines a channel gets when a mailbox, a table, a GitHub repository or a flow's home is tied to it or taken away, a mailbox room's reader lines, and a guest's link running out (CEL5)
---

## What writes a line, and where?
- Owner (2026-12-16, `workflow/decisions-made-workspace-72.md`): what changes a channel writes a system line. Module `includes/workspace/channel_tie_lines.php`; tests `tests/workspace_channel_tie_lines_test.php`.
- `ws_channel_tie_lines($kind, $from, $to, $actor_id, $name)`: the channel left gets "{actor} took the {kind} {name} away from this channel.", the one come to "{actor} tied the {kind} {name} to this channel."; a move writes both, the same home writes nothing (pure `ws_channel_tie_plan()`). Table and flow names stand in “ ”, a mailbox's address and a repository's owner/name bare.
- Only a public or private channel that is not archived takes it (`ws_channel_tie_takes_line()`); no actor (a run nobody is signed in to) writes none.

## Which functions call it?
- Mailbox: `ws_mail_box_save_write()` (a new box with a channel, a box moved, a box moved to the mailbox itself or back) and `ws_mail_box_remove_write()` (Remove). `ws_mail_box_tied_channel()`: 0 for a box kept in the mailbox itself.
- Its room: `ws_mail_room_sync()` writes "{people} now read this mailbox." / "{people} no longer read this mailbox." into the room, from the box's save, a department's and the team's alike; not in an archived room.
- Table: `ws_wtable_home_set()` only. A table made in a channel writes no line: its card in the conversation tells it.
- GitHub: `ws_github_link_save()` and `ws_github_link_remove()`, also when ending the GitHub account removes the links (actor: the person signed in).
- Flow: `ws_flow_save()`, a new flow with a home and a changed home. A flow binned or a table deleted writes nothing.
- The Site Log lines of today stay beside them.

## How does a guest's link running out write once?
- `ws_guest_links_ran_out_run()`, from `ws_tick` (actions.php) and `workspace_recurring_job.php`, every 5 minutes at most: the stretch since the last look is claimed with the `cron_runs` row `workspace_guest_links_ran_out` (a guarded update, as the overdue notices do), at most 2 days back; the first look only sets the mark.
- A timed link whose time fell in the stretch writes "The link of {guest} ran out." in the guest's channel, when it is the guest's last link and the share was not ended (pure `ws_guest_link_ran_out()`). A link a person took back (a new link, Stop sharing, End the conversation) keeps its line of today. A one-time link never runs out by time.

## Are they quiet?
- Through `ws_message_system()` alone: no ring, not counted as unread (the count leaves `sender_kind = 'system'` out), no agent woken. The test reads the three.

Related: docs/memory/plans/channel-event-lines-list.md, docs/memory/workspace/mail-room.md, docs/memory/workspace/workflow-table-channel.md, docs/memory/api/api-github-channel-links.md
