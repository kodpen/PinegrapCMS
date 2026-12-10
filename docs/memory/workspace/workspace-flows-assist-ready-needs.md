---
name: workspace-flows-assist-ready-needs
description: A ready instruction that speaks of one record needs "Over a list": the menu's muted line and offer, the box problem on one job, the one-job system prompt (#14775)
---
## Which ready texts need a list of records? (#14775)
- Each item carries `records` and `suits`: Update a blog post (a blog or a collection), Correct the SEO title and description (Pages with SEO problems), Draft a reply to a comment (Comments), Propose a redirect (Addresses not found). Write the missing translation needs none.
- Such a row shows a muted line "Over a list: <source>". Picked while "Kind of job" is "One job", the menu asks "This ready text works on each record of a list. Change “Kind of job” to “Over a list” …?"; OK sets `mode` list and focuses "Which records" (`assist-source-<id>`), Cancel keeps one job with the text written.
- `ws_assist_ready_needs_records()`: one job with such a text as written is a box problem on `instruction` (`ws_step_assist_problem_list()`): "The ready instruction of the box … works on records of a list: choose “Over a list” and its records, or name the record in the instruction." It stops publishing; a text changed by hand is not one.
- Why: the menu wrote the text whatever the kind of job; flow 14 on dev published with "No problems" and its run failed "The job names no post".
- A run started by hand is about a customer at most (`contact_id`), and a one-job brief carries no record of the run, so the one-job system prompt (`ws_assist_system_prompt()`) now tells the assistant to fail with those two ways out and never to propose starting the flow by hand about a page.

## Where is it tested?
- `test_workspace_flow_assist_ready_instructions_needs` (pure), `test_workspace_flow_assist_box_problem_fields` (the problem, its field, the check), `test_workspace_flows_canvas_ready_instruction_offers_a_list` (Node: the line, the offer taken and declined).

Related: docs/memory/workspace/workspace-flows-assist-ready.md, docs/memory/workspace/workspace-flows-assist-problem-go.md
