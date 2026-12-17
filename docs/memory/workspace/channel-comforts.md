---
name: channel-comforts
description: Start file of the four channel comforts (Mark as unread, Make the owner, the typing line, the grouped message menu): decision, rules, files, what was left out and not tried
---

## What was decided?
- Owner (2026-12-16, agent channel message 2915): the four things a walk through the channels found missing, "Dördü de" (`workflow/decisions-made-workspace-73.md`).
- Built in 2026.11.0 by #15853 (Mark as unread), #15910 (Make the owner), #15927 (the typing line) and #15945 (the message menu in groups).

## Which rules does a change keep?
- No table, no column, no setting: the typing marks live in a stamp file under `data/temp`, the rest in the rows already there. A change that cannot do without one asks first.
- A channel, a discussion and a direct message get each of them where it applies (a direct message and a discussion have no owner to hand over). A talk with an assistant and a mailbox's room get no Mark as unread, typing line or hand-over; the talk keeps its own short menu. The guest's page gets none.
- What the screen does the Site API does too, by the same function: `POST /workspace/channels/{id}/unread` and `POST /workspace/channels/{id}/owner`. The typing line is the screen's alone: applications and agents write no mark.
- Every word through `lang()` with its Turkish (`tools/tr_add.php`).

## Which file holds which comfort?
- Mark as unread: `channel-mark-unread.md`.
- Make the owner in Channel settings, People and agents: `channel-make-owner.md`; its line and notification: `channel-join-leave-lines.md`.
- The typing line over the writing box: `channel-typing-line.md`.
- The message menu with "Make of it ›" and "More ›": `message-menu-groups.md`; the menu's focus and keys: `workspace-context-menu.md`.

## What was left out?
- The Site API's sync carries no `typing`, and no route was asked for; agents and assistants show their work in their own waiting line.
- The hover bar keeps its buttons; only the menu is grouped.
- `ws_channel_owner_in_team()` (`channels.php`) asks what `ws_user_in_team_now()` (`channel_gone.php`) asks; the two were written side by side and one could call the other.

## What was not tried on a real device?
- A long press on a phone opening the menu, More taking the list's place under "‹ Back", and Mark as unread from it (checked at 390 px in Chromium, by a pointer and by touch emulation).
- The typing line between two real devices (checked with two signed-in browsers on a sandbox); the submenu flipping to the left at a window's right edge (a Node test only); browsers other than Chromium.

Related: docs/memory/workflow/decisions-made-workspace-73.md
