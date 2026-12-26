---
name: workspace-mysql8-trial
description: The Workspace walked on MySQL 8.0 with 200 channels and 50,000 messages (2026-12-26): what stood, what was mended, what was not tried
---

## On what was it walked?
- `development` 80eb325b6, MySQL 8.0.46 (128 MB buffer pool), PHP 8.6: 202 channels, 50,000 messages, 5,000 tasks, 1,000 bell lines, two administrators, a member with few rights, a guest, two applications.

## Do the figures match plain SQL?
- Yes for the three people: channel list, unread, mentions, due tasks, the My Tasks scopes, the bell, and opening or refusing public and private channels and 150 task windows. Search and the palette gave nothing from a channel the reader cannot open. (confirmed 1, 2026-12-26)
- The Recycle Bin of a member lists only what they may restore, fewer than the deleted tasks they could see. That is the rule.
- The guest reads their room alone: a reaction, a vote and the panel are refused outside it; system lines are not shown.

## Does an application's day answer as described?
- Yes: request list, claim (second 409), progress, answer, fail, proposals, apply and dismiss by the right person only, undo, polls, report, tasks. Only the poll descriptions were wrong (#21439).

## What happens at the same moment?
- One question, one change, one claim: always one winner, one line, one wake. Edit and answer together both stand. A deleted task answers "not found" to whoever has it open. No deadlock and no lock timeout. (confirmed 1, 2026-12-26)
- An approval and a rejection together were settled in the approver's name: `approval-line-who-decided.md`.

## Which screens were slow, and what do the queries read?
- None: the ten most used screens answered in 90 to 210 ms (three hits each, an administrator; a member 40 to 135), the panel actions behind them (bell, search, palette, a channel, a task's window, the Recycle Bin) in 20 to 160 ms. Only the first hit after a start took 1.2 to 1.4 s. (confirmed 1, 2026-12-26)
- `EXPLAIN` of the some 320 distinct queries: no full read of `ws_messages` or `ws_inbox`. `ws_tasks` (5,000 rows) is read whole by My Tasks for an administrator, its counts, the deleted-task counts and lists and the title search, 6 to 15 ms each.

## What stood on a phone?
- Chromium at 390 x 844 with touch, light and dark: Today, a channel, My Tasks, the Planning Board, the calendar, Flows, a task's window, the bell and the guest's page have no sideways overflow and no script error; words of 40 letters and more wrap; the message box stands above the keyboard; a picture is chosen, sent and opened.
- A notice stands under the keyboard where only the visual viewport shrinks (#21442).

## Do ready setups run to the end?
- "Tell the customer about a delay", "Packed short: look for the missing units" and "A form is paid", switched on through the panel action and started by the real event (the delivery check, a pack closed short, a payment marked): each opened its task and rang the bell once; the customer's mail went out with the next run of the job.
- Their bell lines print the record's tag as code (#21446).
- The scheduled task e-mail with what was missed was sent to two people: 23 and 111 overdue tasks, as SQL counts them.

## What was not tried?
- MySQL 8.4, a real phone and its keyboard, a real push, notices of other panel screens under a keyboard, approvals seen by people not asked, Pinegrap AI (no key), a real mail server, the ready setups' dialog clicked through.
