---
name: call-ring-everywhere-parts
description: Plan call-ring-everywhere, the parts: the call's notification line and its words, the card on every screen, how fast it shows, Accept and Decline away from the channel, a group's call
---

## The notification of a call (CRE1)
- When a call starts in a conversation of two and rings the other person, `ws_call_start()` writes them one `ws_inbox` line of kind `call` through `ws_notify()`: the channel, the call's "started a call" line, the caller as the actor.
- It is queued for the person's devices at once, with no chat wait even while they have the Workspace open: a call rings everywhere. Quiet hours hold it to their end as they hold every line; by then it reads as missed.
- A call is addressed to the person, so the conversation's own notification level does not silence it.
- Words, in the bell (`ui/bell-titles.md`), the inbox and the device's banner: while it rings "{name} is calling you", under it "Voice call" or "Video call"; after the ring ended unanswered "{name} called you", under it "Missed voice call" or "Missed video call". Read from the call's state when the row is drawn: nothing is stored for it.
- The line is marked read when the person accepts or declines, on any device. A missed call's line stays unread. The channel's "missed a call" system line stays as it is.
- A tap on the device's banner or the row opens the conversation; while the call still rings its card is there.
- `GET /workspace/inbox` gives the kind and the two states; `php tools/check_api_schema.php`.

## The card on every screen (CRE2)
- The card of the channel screen as built ("{name} is calling you", "Voice call" / "Video call", Decline, Accept; `workspace/calls-screen.md`), drawn by one script both the Workspace and the panel's frame use: fixed at the top right under the top bar, above a drawer, a dialog and the Assistant column; full width at the top under 576 px. It takes no focus and Escape does not decline.
- Tones as on the channel screen, under the person's sound switch.
- The look: the frame's 20 s unread look (`ui/panel-background-polls.md`) answers `rings` and whether a call is live on the site, read only while the stamp exists. While one is live the page looks every 5 s until none is.
- A browser with notifications on is told at once: the panel's worker, on a push whose pending line is a call, messages the open panel pages, and they look then.
- A hidden tab looks for nothing, as today: the device's banner is what reaches the person there.
- Decline works from any screen. Accept in the Workspace opens the conversation in place and joins. On another panel screen it opens the Workspace in a new tab, so the screen's work stays, and joins there.
- The join is handed over by a mark the click leaves in the browser's own storage for that call, read once and good for a minute. No address ever accepts a call by being opened.
- The card goes when the call is answered or declined or the ring ends.

## A group's call (CRE3)
- Owner (2026-12-16, poll of message 2946): "Bildirim gitsin, zil çalmasın".
- When a call starts in a channel of three or more, each member but the starter gets a `call` line: "{name} started a voice call" (or "a video call"), the channel as its place. Sent to the devices as any line: the chat's wait while the person has the Workspace open, quiet hours, and not at all where the person set the channel's notifications to nothing.
- One line a call: somebody joining writes none. The line is read when the person joins or opens the channel; after the call ended an unread line reads "{name} started a voice call" with "Ended" under it. Nobody "missed" a group's call.
- The card on every screen, silent: "{name} started a voice call", the channel's name, "Join" (filled) and a close cross; no tones, no Decline. It shows once a call, goes when closed, when the person joins, when the call ends or is full, and by itself after 45 s. Join works as Accept does.
- A guest room's call stays as it is: no line, no card.

Related: docs/memory/plans/call-ring-everywhere.md
