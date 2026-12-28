---
name: flow-ready-setups-templates
description: The flow templates the plan flow-ready-setups adds: seven complex ones (content calendar, triage, weekly round, win-back, launch, first week, checked daily job) and eight plain
---

## What holds for each?
- Built by `workspace/workspace-flows-template-format.md` with the setup panel's setting types; dimmed when the site lacks a part. A test builds every graph through the flow check with no problem; each complex one is walked on a sandbox from "Use" to a finished run, and the PR says what was not walked.

## Which are the complex ones?
- Content calendar from a table (RS5): weekly → read the rows of a Data table whose status is "planned" → for each row: Write a post (draft) → set the row to "drafted" with the post's link → approval in a channel → yes: the row "approved" and the link posted; no: a task for the editor with the reason. Settings: table, channel, person.
- Message triage with a follow-up (RS5): a form is submitted → Ask Pinegrap AI sorts it (sale, help, complaint) → sale: lead and a task; help: mail that it arrived and a task; complaint: approval by a manager and a task, high → wait two days → still open: remind the task's person and tell the manager.
- The shop's weekly round (RS9): weekly → three branches side by side: overdue invoices listed and summed; products running low listed; form messages older than two days turned into tasks → one report posted in a channel.
- Win-back ladder (RS6): a customer without an order for a typed number of days → mail → wait seven days → ordered? end → else SMS or a second mail → wait seven days → ordered? end → else task to call and the contact group "Sleeping".
- Product launch (RS6): by hand on a product → Write a post about it (draft) → Ask Pinegrap AI for a short announcement → approval → yes: the announcement posted in a channel and a task to send the campaign; no: a task with the reason.
- A new colleague's first week (RS6): somebody joins a channel → welcome posted → three tasks with due days → wait seven days → check-in → no answer: tell the lead.
- The assistant's daily job, checked (RS6): every day → Complete with an assistant ("Proposes") → nothing proposed: end → else approval in a channel with the summary → the report posted.

## Which are the plain ones? (RS6)
- A return, two ways: return requested → approval → yes: mail with what to do and a task; no: mail with the reason.
- An application scored: above a typed score: task to invite; below: mail of thanks.
- A quote asks for a change: approval by a manager → yes: task to rework; no: mail.
- A shipment problem that stays: problem → task → wait two days → not resolved: tell the manager.
- A shift still open: unfilled → post in a channel → wait a day → still open: task for the lead.
- Before the event: reserved → wait until the day before → mail with the details.
- Store credit about to end: credit given → wait until a week before its end → mail.
- After a course: completed → mail → wait a week → mail with the next course.
