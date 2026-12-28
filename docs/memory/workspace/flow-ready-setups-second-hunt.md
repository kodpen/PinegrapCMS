---
name: flow-ready-setups-second-hunt
description: Second bug hunt of the ready setups and flow templates: those with an assistant, restock, first_week and both win-backs run to the last box; what was fixed, what read clean, what was left
---

## What was walked? (#22814)
- What [[flow-ready-setups-hunt]] left unrun, on a sandbox with a stand-in for the model: its answer good, empty, too long, refused, an HTTP 400 and 503; the assistant switched off after publishing; the channel archived; each approval answered yes, no and never.
- `win_back`, `win_back_steps`, `restock`, `restock_approval`, `first_week`, `product_launch`, `assistant_daily`, `weekly_post`, `draft_answer`, `form_sort`, `form_triage`, and the assistant templates for titles, product texts, page review, SEO, pages not found, events and comment replies.

## What was fixed?
- A customer who ordered on a marketplace stayed in `win_back_steps` and got the second mail and the call.
- `assistant_daily` posted the report without what had been approved, and dropped a question of the assistant.
- `win_back` told the team "asked back" although the contact had not agreed to marketing and no mail went out.
- A second win-back was set up with no word that the customer now gets both mails.
- `product_launch` looked for the product by its short name only, not by the title people see.
- A launch nobody decided on opened the task "not approved".
- A day in a text was the stored `2026-11-27`, and a waiting task's times were UTC (`2026-12-05T09:00:00Z`), in every flow.

## What read clean?
- A model that refuses, is late or is empty: the box tries again or fails, and the owner is told; nothing half-made is sent.
- A customer who opted out while the run waited gets no second mail; a changed address is the one used.
- A comment reply whose proposal still waits is not proposed again at the next start.
- A form's "Complaint" nobody decides on opens the complaint task: meant so.

## What was left?
- `first_week` went on after the newcomer left (#22828), `win_back_steps` asked to call a deleted contact (#22829): such a run now ends by itself, `workspace-flows-run-person-gone.md`.
- A contact without a name is greeted by the e-mail address (`ws_events_person_name()`): so everywhere in the product.
- Not run: `form_rows` (needs a data table), `assist_translations`, `assist_translate_announce`, `assist_blog_upkeep` (not offered on the sandbox), `content_calendar`, `post_digest`; a wait over a clock change or the new year; a flow edited or paused with runs waiting; a list or page deleted later.

## How is it tried again?
- Tests: `tests/workspace_flow_ready_second_hunt_test.php`. The model's address is set to a small local server that answers what the case needs; time passes by setting `wake_at` and `wait_key` back.

Related: docs/memory/workspace/flow-ready-setups-third-hunt.md (walked what was not run here), docs/memory/workspace/flow-ready-setups-hunt.md, docs/memory/workspace/workspace-flows-template-two-ways.md, docs/memory/workspace/workspace-flows-quick-setup-review-recipe.md
