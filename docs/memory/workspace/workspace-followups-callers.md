---
name: workspace-followups-callers
description: Who opens a Workspace follow-up besides the customer card (ERP jobs, Content review, prototype comments, Hot Contacts, survey scores), as whom, where, with $once or not
---

## Who calls ws_followup_task_open() besides the customer card?
- Sales quote expiry (#1826, `erp_quote_expiry_followups()`, off unless `ERP_QUOTE_EXPIRY_FOLLOWUP`): as the quote's `created_by`, on the account's customer channel, `$once` true (erp/erp-alerts.md).
- Overdue receivables (#1860, `erp_overdue_followups()`, off unless `ERP_OVERDUE_FOLLOWUP`): as `ERP_OVERDUE_FOLLOWUP_USER` or the invoice's `created_by`, on the account's customer channel, `$once` true (erp/erp-overdue-reminders.md).
- Prototype comments' "Make a task" (#10459, `pg_proto_comment_task_open()`): as the designer, the page tagged, no channel, `$once` false, the guest's words quoted as data (designer/designer-prototype-comments-task.md).
- Hot Contacts' Remind me: `visitors/lead-hot-contacts.md`.
- A low survey score (FD5, `pg_feedback_followup_start()`): as the answer's owner, on the survey's channel, the contact and record tagged, `$once` false (platform/feedback-followup.md).
- Content review's "Make a task" (CH3, `pg_content_review_task_open()`): as whoever pressed, for the item's person, the page or form tagged, no channel, `$once` true (platform/content-review-announce.md).

## Which of them are jobs?
- Quote expiry, overdue receivables and the low survey score pass `$job` true; the others are a person's and are asked about somebody away (`task-handover-away.md`). `$once` does not tell the two apart.

Related: docs/memory/workspace/workspace-followups.md
