---
name: workspace-flows-template-complex
description: Complex flow templates, with branches, a wait and a follow-up: Message triage with a follow-up (form_triage), Content calendar from a table (content_calendar), the language a template writes in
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
- In code: every text by plain `lang()`; `ws_flow_site_worded()` puts the mail's subject and body into the site's language (`workspace-flows-recipe-format.md`). What the model is told of a post visitors read stands inside `pg_site_lang()`, as that rule covers only what a box sends. The words of the mail stand in every shipped language pack (`core/customer-mails-every-pack.md`).

## What does "Content calendar from a table" do?
- `content_calendar` (category Site, PR #21171): Monday 08:00 → Read rows (at most 5 with the status planned and a topic) → For each: Write a post (a draft, never live) → the row gets the drafted status and the draft's link → an approval in the channel → approved: the row's status and a message with the link; rejected, expired, taken back or not asked: a task for the person, with the link.
- A row that fails stops alone; after the loop the person is told how many could not be finished. One whose draft was not written stays planned for the next week.
- A row waits for the one before it: 5 × (6 hours to write + 24 to answer) stays under a week, so the next Monday reads no row of a run still open. Keep it so when a limit changes; a test counts it.
- The columns are asked by the roles setting (`workspace-flows-template-roles.md`). On a site with several places for posts, publishing asks for the place on the Write a post box.
- The reason of a rejection is not in the task: an approval gives it as a value only with a written answer, which approving would then need too. The task says where it stands.

## What does the third of them wait for?
- "The shop's weekly round": architect (2026-12-25): it waits for a box "Find records", a step of its own (RS9); today's boxes only count overdue invoices, low stock and unanswered messages.

Related: docs/memory/workspace/workspace-flows-template-adding.md, docs/memory/workspace/workspace-flows-template-roles.md, docs/memory/workspace/workspace-flows-template-form-sort.md
