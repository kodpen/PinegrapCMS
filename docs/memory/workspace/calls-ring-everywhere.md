---
name: calls-ring-everywhere
description: A Workspace call reaches the person on every screen and phone: the call's notification, its card on every panel screen, a group's silent card with Join; rules, which file holds what
---

## What was decided?
- Owner (2026-12-16, agent channel message 2943): a call tried with a team member reached neither her phone nor her screen; the call's card shows on whichever screen the person is on and goes to their phone as a notification; a call not answered stays an unread missed call (`workflow/decisions-made-workspace-74.md`).
- Before: a call rang only in a browser tab showing the Workspace with a channel open; no notification was written, so no device was woken, and a missed call was a system line that rang nobody.
- Owner (2026-12-16, poll of agent channel message 2946): "Bildirim gitsin, zil çalmasın": a group's call notifies its members and shows a silent card with Join; it never rings, so a channel of fifty never rings at once.
- Built in 2026.11.0 by #15825 (the notification), #15882 (the card on every screen) and #15917 (a group's call).

## Which rules does a change keep?
- No table, no column, no setting: the notification is a `ws_inbox` line of kind `call`, its words read from the call's state when it is drawn.
- No service of its own: the device is woken by the site's own push queue, a browser's and a team device's alike (`workspace-push-delay.md`, `api/api-native-push.md`). Only a phone with the site's notifications on hears it; quiet hours hold it to their end.
- Who is rung is decided in one place, `ws_call_rings()` (`ws_call_rings_for()` for a look); the card and the notification ask it and never keep a rule of their own.
- A site where nobody is in a call pays nothing more: a look carries rings only while the stamp says a call is live (`calls-signalling.md`).
- With calls switched off nothing of this shows or runs. No address accepts a call by being opened; a hidden tab looks for nothing, the device's banner reaches the person there.
- A guest room's call stays as it was: no line, no card (`calls-guest.md`).

## Which file holds what?
- The `call` line, its words while it rings and once missed, when it is read, the bell, the Workspace inbox, `GET /workspace/inbox`: `calls-notification.md`.
- The card on every screen, the look that brings it, the tones, Decline, Accept in place or in a new tab: `calls-ring-card.md`.
- A group's line ("{name} started a voice call", "Ended") and its silent card with Join: `calls-group-ring.md`.
- The ring on the channel screen: `calls-screen.md`; a group's head with Join: `calls-group.md`.

## What was not tried on a real device?
- A phone or a browser woken by a call's push: the banner, its tap opening the conversation, the open panel pages told at once by the worker (the sandbox has no push service).
- A group's line held by the chat's one-minute wait while the person has the Workspace open.
- The card's tones by ear (the sandbox browser had no speaker).

Related: docs/memory/workspace/calls-overview.md, docs/memory/workspace/calls-comforts.md
