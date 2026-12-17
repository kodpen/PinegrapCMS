---
name: call-ring-everywhere
description: Plan (owner 2026-12-16): a Workspace call's card on every panel and Workspace screen, a notification of the call on the person's devices, a missed call left unread; steps CRE1-CRE4
priority: 4
---

## What is it for?
- Owner (2026-12-16, agent channel message 2943): a call tried with a team member reached neither her phone nor her screen: "arama barı hangi ekranda olursa olsun çıksın ve telefonuna bildirim olarak gitsin" (`workflow/decisions-made-workspace-74.md`).
- Before: a call rang only in a browser tab that showed the Workspace with a channel open; no notification was written for it, so no device was woken, and a missed call was a system line that rang nobody.
- How each part is put together: `plans/call-ring-everywhere-parts.md`.

## What holds for every step?
- No table, no column, no setting: a new `ws_inbox` kind `call`. A step that cannot do without one asks (Working mode 10).
- No new service: the device is woken by the site's own push queue, a browser's and a team device's alike (`workspace/workspace-push-delay.md`, `api/api-native-push.md`).
- A site where nobody is in a call pays nothing more: a read carries rings only while the stamp says a call is live (`workspace/calls-signalling.md`).
- Who is rung is decided in one place, `ws_call_rings()`; the card and the notification ask it, never a rule of their own.
- With calls switched off nothing of this shows or runs.
- Every new word through `lang()` with its Turkish (`tools/tr_add.php`).

## The steps (claim as `[plan:call-ring-everywhere] CRE1 — …`)
The plan's holder marks lines `free`; a line without the word waits. A `free` line that says "after" is given out once the steps it names have landed.

- CRE1 (M) `free` The notification of a call: the `call` line written when a call starts to ring, sent to the person's devices without the chat's wait, its words while it rings and after it was missed, read when the person answers or declines; the bell's row, the Workspace inbox's row, the Site API's inbox. Tests of who is notified and of the line's words and state, red first. Screen check: the bell and the inbox with a ringing and a missed call, 1440 and 390 px.
- CRE2 (M) `free` after CRE1: the call's card on every panel screen and on the Workspace's screens with no channel open: the look that carries the rings, the card, its tones, Decline, Accept. Tests of the look's answer and of the pure browser parts. Screen check with two signed-in browsers: the dashboard, an order, the Workspace's start, a phone's width, dark.
- CRE3 (M) `free` after CRE2: a group's call, as `call-ring-everywhere-parts.md` says under "A group's call". Tests; screen check with three accounts.
- CRE4 (S) after all: close-out, by the architect: `workspace/calls-overview.md`, `calls-screen.md` and `calls-group.md` corrected, `workspace/calls-ring-everywhere.md` written, this plan and its parts file deleted.

Related: docs/memory/plans/call-ring-everywhere-parts.md, docs/memory/workflow/decisions-made-workspace-74.md
