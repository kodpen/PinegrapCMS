---
name: workspace-flows-template-two-ways
description: Eleven flow templates with two ways out or a later second look: win-back, product launch, first week, checked daily job, returns, scores, shifts, events, credit, courses
---

## Which templates, and where?
- `includes/workspace/flow_templates_ways.php`, required by `ws_flow_templates()` where the list is made, never by `bootstrap.php`; what they need of the person and site: `ws_flow_templates_ways_fill()` (fill key `ways`), from lists the canvas already read (`ws_flow_js_config()`): read again, the gallery cost five queries more.
- `win_back_steps` (the ready setup is `win_back`; one key names one entry): 30 days without an order; e-mail, a week, SMS where one can leave, else a second e-mail, a week, a call task and a contact group. An order ends the run (`leave`: `order.created` and `marketplace.order.imported`; a marketplace order announces only the second, #22814).
- `product_launch`: asks which product (found by its name or its title, #22814), Pinegrap AI drafts post and announcement, an approval, then the channel and a task for the campaign.
- `first_week`: three tasks for the colleague chosen, a talk after seven days, a notice when nobody talked in two.
- `assistant_daily`: an assistant's job at level "Proposes", never above; its report is asked about before it is posted. What is posted is the summary and what became of each proposal; its question goes to the approval (#22814).
- `return_two_ways`, `application_scored` (7 or more after two reviews), `shipment_problem`, `shift_open`, `before_event`, `credit_ending`, `after_course`; `quote_two_ways` and `weekly_round` have files of their own.

## Who is written to, and in which language?
- What leaves the shop is in the site's language, what its own people read in that of whoever pressed Use (`ws_flow_site_worded()`).
- Win-back mails and SMS and the second course mail have purpose `marketing`: the box asks consent; refused is `done` with `sent` 0, so the ladder goes on to the call task. Answers about a return, a quote, an application, a booking or a credit are `info` and ask none. Sending hours are the site's (off by default).

## Why has every approval a line for expired and withdrawn?
- An outcome `expired` or `withdrawn` with no line ends the run as failed; only an unwired `rejected` ends quietly. Each of the six approvals has both (`test_flow_ways_unanswered_approval_has_a_way`). A launch nobody decided on opens its own task, never the one that says "not approved" (#22814).

## How does a day-before mail wait for a far date?
- A Wait box holds 90 days at most. `before_event` and `credit_ending` rest 30 days and look again (an arrow back, fourth part `back` of an edge) until the date is within 85 days, then wait until it. No date ends the run.

## Why does a solved shipment problem not end the run?
- The task closes it: finished within two days nobody is told. `leave` on `shipment.problem_resolved` would leave the task open with no run behind it.

## What do people pick themselves?
- `product_launch`: where the post goes, on a site with several places for posts (`workspace-flows-template-post-place.md`).
- `win_back_steps` asks a contact group filled by hand; the setup's list is the contact group box's own, not that of the e-mail box.

## How is a moment of the start shown?
- A start value named `…_at` is written in the site's date and time in texts people read, in every flow (`workspace-flows-delay-box.md`).

## What was walked (#21367)?
- Every way on a sandbox but `partial` of the daily job, a failed SMS, and `withdrawn` of the return and the daily job; Pinegrap AI's answers were scripted, no SMS provider was called.

Related: `workspace-flows-template-quote-change.md`, `workspace-flows-template-weekly-round.md`, `workspace-flows-template-complex.md`, `workspace-flows-template-events.md`
