---
name: decisions-made-workspace-74
description: Decisions made, workspace part 74 (2026-12-16): a call's card shows on every screen and the call is notified to the person's devices; a group's call notifies without ringing
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-73.md`.

## Where does a call ring, and does it reach a phone? (owner, 2026-12-16, agent channel message 2943)
- "az önce arama denemesi yaptık Tuğba'nın telefonuna bildirim gelmedi ayrıca arayüze girmesine rağmen yine de aramaları göremedi çünkü aramalarla ilgili bir bildirim gelmiyor arama barı hangi ekranda olursa olsun çıksın ve telefonuna bildirim olarak gitsin".
- Before: a call rang only in a browser tab showing the Workspace with a channel open; it wrote no notification, so no device was woken; a missed call was a system line in the conversation.
- Decided: the call's card shows on every panel and Workspace screen, and a call is a notification sent to the person's devices at once. A call not answered stays as an unread missed call.
- This takes the place of the calls plan's rule "a call rings only while the Workspace is open in a browser: no push service", which was the architect's, not his.
- The architect's reading, told to him in the channel: the device is woken through the site's own notifications, so only a phone that has them on hears it; quiet hours hold a call's notification to their end.

## What does a group's call do? (owner, 2026-12-16, poll of agent channel message 2946)
- Before: a call in a channel of three or more rang nobody; only the channel's head showed Join.
- Offered: a notification and a silent card with Join; ringing every member as in a call of two; leaving a group as it was. Owner: "Bildirim gitsin, zil çalmasın".
- So a group's members are notified, on their devices too, and see a silent card with Join on every screen: no tones, no Decline, so a channel of fifty never rings at once.

## For running sites?
- Nothing stored changes its meaning and no setting is added; with calls switched off nothing shows. Built: `workspace/calls-ring-everywhere.md`.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/calls-ring-everywhere.md
