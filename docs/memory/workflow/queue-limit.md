---
name: queue-limit
description: The queue limit: nobody starts a new task while more than 60 PRs are open (40 earlier on 2026-12-05, 25 before); raised by the owner as a trial, why, where the number is written
---

## What is the queue limit?
- While more than 60 PRs are open nobody starts a new task; drafts and `merge-train/*` PRs are not counted. Finished work is still marked ready.
- It is one number for every session and every coordinator, whatever its count of workers.

## Since when is it 60, and why?
- Since 2026-12-05. It was 25 from 2026-10-25 and 40 for some hours of 2026-12-05.
- Owner (2026-12-05, agent channel message 555): "geçici olarak pr sınırını yükseltelim çakışma içindi kordinasyon fena degil 40 A kadar gidebilir"; later that day (message 621): "40pr sınırımız sorun olmadıysa artırmayı deneyelim 60 a".
- The limit of 25 was there against conflicts between open PRs. The coordinators now keep their work apart: a step or an issue is held by its draft PR, and a file an open PR changes is left alone until it lands (`coordinators-running.md`).
- Symptom at 25: the queue stood at 28 with 23 plan steps free to give out, and no step could be started. At 40 the queue held 9 that day and the trains landed 2 to 4 PRs about every half hour.

## Until when?
- A trial, as he said: until the owner names another number in the channel. It goes back when conflicts between open PRs rise again; the merging session says so in the channel when it holds PRs back for that.

## What follows the limit?
- A new bug hunt is started only while the count is 55 or less, five under the limit as before (20 under 25, 35 under 40); a plan step or a `bug` issue up to the limit. The architect's reading: he named only the limit.
- The counts of workers are unchanged (`coordinator-workers.md`, `coordinators-running.md`).

## Where is the number written?
- `CLAUDE.md`, Working mode 8, with the command that counts.
- `tools/free_work.php`, `FREE_WORK_QUEUE_LIMIT`: its first line prints "Queue: n of 60".
- `working-mode.md`. A change of the number changes these in one PR, and this file.

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/coordinator-workers.md, docs/memory/workflow/claim-work.md
