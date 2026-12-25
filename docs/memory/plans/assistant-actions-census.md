---
name: assistant-actions-census
description: Plan assistant-actions: what Pinegrap AI and Claude could not do on 2026-12-23, five trials on a dev site and the code read: tasks, plans, variant products, screen fill, MCP
---

## What was tried, and what happened? (dev site, Pinegrap AI, 2026-12-23)
- "Open a task with three steps": the task was opened with the steps written into its description and an empty checklist. `propose_task` has no checklist.
- On that task, "tick step 1, set the description and priority, add a fourth step, give it to somebody": one card (description, priority). No tick, as the checklist was empty; no item added, as a checklist change cannot stand with a description.
- "Give three people a task each and add a meeting for the three": 18 steps, the answer said three task cards stood below, and none was drawn, also after a reload. The meeting was refused for a missing end time, and "the plan record has no attendee field".
- "Add a variant product (sizes, colours, prices, stock, category, VAT, weight, brand)": first a group and two option cards and "apply, then write to me again"; then one card listing six SKUs only, and "enter VAT, weight and brand yourself on each variant". `<#product_attribute:5>` stood raw in the text.
- Add Product with "Watch my screen" on, "fill these fields, do not save": "I can only read the screen".

## What does the code say about tasks and plans?
- `propose_change` keys a new record as `type:create:new` (`includes/workspace/ai.php`): a second new task, plan item or product of one answer is written into the first.
- The `task` kind lacks a custom field's value, `refs`, `blocked_by`, department and reminder; labels, column, due time and estimate only on a task that exists; one tick, one clear, one added item a change. The API's `$task_fields` take all but a checklist.
- `plan_item` is made for the applier alone (`ws_ai_wk_plan_data()`); the route takes `people`, `scope`, `department_id`, `meeting_url`, `contact_id`. `ws_event_save_check()` ends a timed item at 10:00 when no end is given, so a 14:00 start is refused.
- Decisions: `read_channel` gives the request's own channel's last ten; Claude has `workspace.decisions.list`, `workspace.messages.mark`, `.item_task` and `workspace.approvals.create`, Pinegrap AI none.
- A person's own plan: Pinegrap AI reads; Claude's own connection writes, without the roadmap's steps.
- Bulk: `ws_bulk_create_types()` holds `product` alone; `ws_bulk_types()` no task.

## And about products?
- No shipping zone is given by `POST /products`, the variant set route or either Workspace writer; `validate_product_for_destination()` refuses a product with none; the screen ticks every zone.
- The fields each side lacks: `assistant-actions-steps-products.md`.
- A variant set by Pinegrap AI needs option ids that exist, so attributes are applied a turn earlier; `ws_ai_variant_attributes_guide()` says they cannot be made, yet kind `product_attribute` makes them.

## And about Claude over MCP?
- Every route is a tool unless marked (`pg_mcp_route_is_offered()`): 702 tools of 929 routes; a caller sees those its permissions cover. The consent presets tick no record write (owner 2026-10-24).
- The owner's test connection held no tasks permission, so it listed `workspace_tasks_changes_propose` and no task tool.
- No MCP road: the screen (`look_at_screen`), `search_records`, `find_screen`, `find_post_homes`, `draft_post`, a bulk card outside a channel.
- `ws_ai_parity()` checks routes against Pinegrap AI's tools only: not the other way, not MCP; eight store and content families carry no list of write routes.

## And about the screen?
- `pg_assistant_watch.js` sends labels and values, no key, type or choices; rich text is not read. Nothing writes an answer into a panel form; the canvas's Assistant tab is the model (`ui/image-editor-assistant-steps.md`).
- The column asks the server only while a request runs, so nothing outside a talk can ask for a look.

Related: docs/memory/plans/assistant-actions.md
