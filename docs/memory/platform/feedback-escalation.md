---
name: feedback-escalation
description: The 48-hour escalation of a low survey score's follow-up task: which tasks, to which escalation user, claimed once
module: feedback_followup
---

## When is a follow-up escalated?
- `pg_feedback_job_run()` calls `pg_feedback_escalation_run()` every run, before the sending-hours check: tasks still todo, doing or waiting 48 hours after their `created_at`, `escalated_at` 0, the survey's `escalation_user_id` set (`pg_feedback_escalation_due()`), answers of the last 90 days read by the (`survey_id`, `answered_at`) key, 200 a run.
- Only to an enabled escalation user (`pg_feedback_escalation_query()` joins `user`); with a deleted or disabled one the answer stays unclaimed until the survey names another.
- `escalated_at` is claimed first, then the user is added by `ws_task_set_assignees()` as the task's creator: the "assigned" notice tells them.

Test: `tests/feedback_followup_test.php`.

Related: docs/memory/platform/feedback-followup.md
