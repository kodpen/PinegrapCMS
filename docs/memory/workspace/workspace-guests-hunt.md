---
name: workspace-guests-hunt
description: Bug hunt of Workspace guest rooms (2026-12-05, PR #13600): quote before a clear, deleted poll, link time, doubled marks, cookie, task cards; six faults fixed, one question decided after it
---

## What was the area?
- `includes/workspace/guests.php`: starting a guest room, links (once, timed), relink and end, sharing a team channel, the claim and the guest session, what the guest page lists and what a guest may do (send, answer, react, vote, tick). `approval_guests.php` and `approval_agents.php` were another hunt's (#13578).

## What did it fix? (#13600)
- A guest's answer took any parent id of the room and the page quoted its sender and first 120 characters without the clear floor: a guest read the earlier conversation. Send and quote now ask `ws_guest_quote_reached()` (`workspace/workspace-guest-cleared-room.md`).
- A guest voted in a poll whose question staff had deleted; the panel and API refuse it. Now `ws_guest_poll_reached()`.
- A timed link with a time not offered made the room anyway (an orphan, the next try named "(2)"), and Relink reopened an ended room or share before refusing. `ws_guest_link_choice_error()` is asked before any write.
- `ws_guest_clean_text()` took a fence, `:::` or `/` at a line start once: "``````" kept a code fence, "::::::" a titled block for the staff's screen. Now taken until none is left.
- A one-time link's cookie ended 30 days after the claim while the session lasts while used: a daily guest was asked for a link on day 31. Renewed when the seen time is written (`ws_guest_cookie_renewed()`).
- A task card moved or renamed touched no message, so the guest's open page kept the old card. The page's mark carries the task cards' times (`ws_guest_signature_mark()`).
- Tests: `tests/workspace_guest_rooms_test.php`.

## What read clean?
- Links: one guest one link, a new link ends the old sessions, the one-time claim is atomic (`used_at = 0`), the token only as its hash and behind "#".
- Session: every request reads session, guest, link and room again; csrf with `hash_equals`; read-only guests refused send, react, vote, tick.
- File and live page reach, reactions and ticks after the floor; agents' lines as `guest-agent-lines.md`; rate limit.

## What is left as a question?
- A browser already in one guest room that opened another guest's link was shown the first room. Opened as #13632; the owner decided the person is asked (`workspace/workspace-guest-link-other-room.md`).
- Ending an already ended room or share wrote its system line again and moved who ended it and when (a second manager, a drawer left open). Fixed later: `ws_guest_end()` and `ws_channel_share_change()` (since #19012 through `ws_guest_way_in_close()`) claim the end with `AND ended_at = 0` and write nothing more when it was ended already.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-guest-cleared-room.md
