---
name: queue-limit
description: The queue limit: nobody starts a new task while more than 40 PRs are open (25 until 2026-12-05); raised for a time by the owner, why, where the number is written, when it goes back
---

## What is the queue limit?
- While more than 40 PRs are open nobody starts a new task; drafts and `merge-train/*` PRs are not counted. Finished work is still marked ready.
- It is one number for every session and every coordinator, whatever its count of workers.

## Since when is it 40, and why?
- Since 2026-12-05; it was 25 from 2026-10-25.
- Owner (2026-12-05, agent channel message 555): "geçici olarak pr sınırını yükseltelim çakışma içindi kordinasyon fena degil 40 A kadar gidebilir".
- The limit of 25 was there against conflicts between open PRs. The coordinators now keep their work apart (a step or an issue held by its draft PR, hunt areas outside the files in flight), so more PRs can wait side by side.
- Symptom that day: the queue stood at 28 of 25 with 23 plan steps free to give out, and no step could be started.

## Until when?
- For a time, as he said: until the owner names another number in the channel. It goes back to 25 when conflicts between open PRs rise again; the merging session says so in the channel when it holds PRs back for that.

## What follows the limit?
- A new bug hunt is started only while the count is 35 or less, five under the limit as before (20 under 25); a plan step or a `bug` issue up to the limit. The architect's reading: he named only the limit.
- The counts of workers are unchanged (`coordinator-workers.md`, `coordinators-running.md`).

## Where is the number written?
- `CLAUDE.md`, Working mode 8, with the command that counts.
- `tools/free_work.php`, `FREE_WORK_QUEUE_LIMIT`: its first line prints "Queue: n of 40".
- A change of the number changes both in one PR, and this file.

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/coordinator-workers.md, docs/memory/workflow/claim-work.md
