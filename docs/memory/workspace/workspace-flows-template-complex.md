---
name: workspace-flows-template-complex
description: Complex flow templates, with branches, a wait and a follow-up: Message triage with a follow-up (form_triage), the language a template writes in, what the other two of the first three still lack
---

## What does "Message triage with a follow-up" do?
- `form_triage` in `ws_flow_templates()` (category Site, PR #21171): form.submitted → Read a record → Pinegrap AI box in classify mode on `{{node.read.answers}}`, outcomes Sale, Help, Complaint.
- Sale: the customer gets a channel and a task opens. Help: the sender gets an answer that the message arrived and a task opens. Complaint: an approval in the chosen channel, then the task. None of them: the person is told.
- Every task waits 48 hours (`timeout`). One still open then goes on by `timeout` to one shared pair of notices: its person, and the manager.
- The setup asks a person (tasks, reminder, unsorted messages) and a channel (the approval). The manager and the approver are whoever pressed "Use"; one person in both places gets both notices.

## Why do some boxes have a `failed` arrow?
- A sender who is no contact fails "Take the customer to a channel": the arrow goes to an End box, so the run is not marked failed; the sale's task stands beside it.
- An approval that cannot be asked (the channel's message limit, met on a sandbox with many complaints in a minute) opens the complaint's task, so the complaint is not lost.
- The AI box has none, as in `form_sort`: a form never sorted fails the run and the owner is told.

## In which language does a template write?
- Architect (2026-12-25): what a template sends to somebody outside the shop (a buyer, a subscriber, a visitor who wrote) is written in the site's own language, never in the panel language of the person who presses "Use"; what it writes for the shop's own people stays in that person's language.
- In code: the mail's subject and body are built inside `pg_site_lang()`, the rest by plain `lang()`. The words of the mail stand in every shipped language pack (`core/customer-mails-every-pack.md`).

## What do the other two of the first three lack?
- "Content calendar from a table" needs a setting type that matches roles (date, status, channel) to the columns and choices of the table picked in the setup; the panel has none.
- "The shop's weekly round" needs a box that lists overdue invoices, products low in stock and unanswered messages; the boxes only count them.

Related: docs/memory/workspace/workspace-flows-template-adding.md, docs/memory/workspace/workspace-flows-template-setup.md, docs/memory/workspace/workspace-flows-template-form-sort.md
