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
