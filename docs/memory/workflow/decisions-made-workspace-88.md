---
name: decisions-made-workspace-88
description: Decisions made, workspace part 88 (2026-12-21): a Workspace task can be deleted and brought back for 30 days; one column on ws_tasks is approved for it
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Can a Workspace task be deleted? (owner, 2026-12-21, agent channel poll 336, message 4764)
- Before: a task was never deleted, on a screen or over the API; it could only be set to "Cancelled", and stayed among the finished ones.
- Owner (message 4763): "kanalda atanan görevi silmeyi bulamadım asdasdas isimli kanaldaki görevi silmek istedim öylesine oluşmuş bir görevdi onu kaldıramadım".
- Offered: deleted and brought back for 30 days (one column on the task table); deleted at once and for good; no delete, cancelled tasks hidden. Owner: "Silinsin, 30 gün geri getirilebilsin".
- So: the task menu has "Delete". The person who made the task and those who manage its channel may delete it. A deleted task leaves every list; within 30 days it can be brought back, after that it is deleted for good.
- Schema approved with the answer: one column on `ws_tasks` that marks a deleted task and when. Any other column or table is asked again.

## What is the architect's, not his?
- Architect (2026-12-21): the 30 days are the site's bin time (`recycle_retention_days`, 30 unset), as for workflow tables (`workspace/workflow-tables-bin.md`); who deleted is read from the task's history, not a second column.
- A task whose time is on an invoice is not deleted for good by the sweep or by a person; it stays in the bin with its reason. A sub-task of a deleted task stays a task; its parent's line returns with a restore.
- Over the API and by an assistant a delete asks every time (`plans/pinegrap-ai-claude-parity.md`'s writing rule); deleting for good is a person's own.

## Is it built?
- Yes, in 2026.11.0: #17253 the column, the gate and every reader (`workspace/task-bin.md`); #17274 the screens (`workspace/task-bin-screens.md`); #17275 the API, webhooks and assistants (`workspace/workspace-api-task-bin.md`).

Related: docs/memory/workspace/task-bin.md, docs/memory/workspace/workflow-tables-bin.md, docs/memory/workspace/workspace-task-read-page.md
