---
name: bug-hunt-areas-mail-remind
description: Bug hunt of Workspace e-mail reminders (Remind me later, Remind me if no answer comes; mail_remind.php, 2026-12-08): the fault it fixed and what read clean
---

## What did the hunt of e-mail reminders fix?
- A reminder on a WhatsApp or SMS conversation (which has no subject) reached the inbox and the bell as "Reminder: (no subject)" with nothing under it when the customer had no name. `ws_mail_remind_line()` now names it as the E-mails list does: the customer's name with the number under it, or the number alone; an e-mail keeps its subject with the customer under it (`workspace/mail-remind-later.md`).

## What read clean?
- The times of In an hour, Tomorrow morning and Next week in the person's zone (Sunday and Monday included), Choose a time through Send later's limits, the API's moment written in the person's zone.
- The claim of a wake (`woken_at` set where 0), so the job, the screens' poll and a new mail never tell twice; the row dropped with nothing told for a gone conversation, a channel no longer read or a no-answer mail undone, cancelled or deleted.
- The list and count leaving a waiting conversation out, a search still finding it, a woken one reading unread until opened or Mark all as read, Cancel reminder bringing it back.
- An incoming e-mail or phone message waking Remind me later and ending Remind me if no answer comes; a bounce and an automatic loop mail do not, a Sent folder copy does not.
- The pane's button and menu, the Choose a time drawer, the No / 1 / 3 / 7 days field on Reply by e-mail and New e-mail (Forward uses New e-mail's action), the API's remind_days check.

## What was left, and why?
- The inbox line finds its conversation by the conversation's card; a conversation whose card was replaced later (its first card deleted) loses the link on an older line. Rare, and the line still opens the E-mails screen.
