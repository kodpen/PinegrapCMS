---
name: assistant-job-leave
description: A talk's leave for one job: what a job is ("Go on"), the card that asks, each choice, what always asks, where it is kept, applied_by_kind assist with no job
---

## What is a job?
- Owner (2026-12-14, `workflow/decisions-made-product-234.md`): leave for one job; what cannot be undone asks every time.
- One request a line of the person asks, and the requests started by a button of its own answers: "Go on".
- Architect (2026-12-16): every line the person types is a new job, so a leave never reaches it; it ends with the job.
- An answer says more steps follow with `more` true: Pinegrap AI's `answer` tool takes it in a talk only, Claude's `POST /workspace/claude/requests/{id}/answer` as the body's `more`. "Go on" is a quiet button under it (`go_on` on the answer line), never on an answer already taken up; under a leave the job goes on by itself (`assistant-job-goes-on.md`); at most `WS_TALK_JOB_MOST` (20) requests a job.
- A question's options are no button yet (no talk answer carries them); one added ties its request the same way.

## When does the card ask?
- On the job's newest answer when it proposes two changes or more, or the job says more steps follow, while something is left to decide (`ws_talk_leave_state()`). Once every change is decided it closes, in this tab, after a reload and in another tab; "Go on" stays (`assistant-job-goes-on.md`).
- With nothing to follow, it asks only while a change it may apply waits. The quiet line "Leave given" stays on the first answer.
- "May the assistant apply this job's steps without asking?", "Steps that cannot be undone, a product's "on sale" and an offer's status are still asked one by one.", "For this job" (filled), "This time" (quiet, while a change it may apply waits), "No". `pgAssistantCards.leave()`, above the first card, laid out by `assistant-asking-cards.md`.

## What does each choice do?
- `api.php assistant_talk_leave` (assistant, request_id, choice) → `ws_talk_leave_decide()`: only the person's own job's first request.
- "For this job": the leave is kept; every waiting change of the job that may be applied is applied now, and each later request's changes as its answer is stored (`ws_talk_job_answered()` from `ws_ai_step()` and Claude's answer route).
- A line of the person still unread ends the leave before the next change (`ws_talk_added_unread()`); the rest stay on their cards.
- "This time": the first waiting change it may apply; nothing kept, the card asks again.
- "No": kept as no; the card goes, every change stays a proposal.
- "Take it back" on the quiet line "Leave given for this job": `back_at` set; from the next change on nothing is applied; what was applied keeps its Undo. Then "Leave taken back for this job".

## Which changes always ask?
- `ws_talk_leave_kinds()` classes every kind of `ws_change_types()` may or asks; a kind not listed asks and `tests/assistant_job_leave_test.php` fails. Asks: order (its fields reach the customer), comment (a reply goes to a visitor), page_publish (a post), user, setting, erp_account, erp_quote, return, gift_card.
- A may kind still asks when `ws_change_tier()` gives tier 3 (deletion, invoice, money field, a field it does not know, an order's status).
- Putting a product on sale and switching an offer ask too: `sale-flags-ask-a-person.md`.
- Under a standing leave such a card says "This cannot be undone, so it is asked." (`asks` on the card).
- A change that names a new record still asked waits with it, its card says so (`assistant-new-records.md`).
- Once the person's own plans or memory were opened, what others read (`assistant-writes-at-once.md`).
- Bulk asks, but `mail_state` (`pinegrap-ai-mail-state.md`).
- A change the person could not make is refused by `ws_change_apply()` and stays a proposal, with the refusal's sentence on its card (`refused` in the work file). Not reached: Studio, Console.

Related: assistant-job-leave-kept.md, assistant-job-goes-on.md, ui/assistant-panel-cards.md, workspace-flows-assist-applies.md, agent-risk-tiers.md
