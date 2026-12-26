---
name: workspace-flows-recipe-assistant
description: "Complete with an assistant" as a step of a ready setup in Flows quick setup: its job preset set by the server, who is offered it, what a site lacks, the five setups
---

## How does a ready setup carry an assistant's job? (#21327)
- `$make->assist($instruction, $job)` (`WsFlowRecipeParts`), one in a setup, not inside another box. `$job`: `proposes` (area keys; every area when not given), `source` (a list's records), `record` (`product`, `page`: only who reads those is offered it), `closes_in`. Code: `includes/workspace/flow_quick_assist.php`, loaded where the recipes are read, not by `bootstrap.php`.
- The box stays in `ws_flow_quick_kinds_left_out()`: it is in no list of single steps.
- A later step reads the job by its place: `{{node.step1.summary}}`, `proposed`, `count`, `error`. The next step comes on "always": the person is told however the job ended.

## What does the dialog ask?
- Only "What should it do" and "Report to" (`assistBrief()` in `workspace_flow.js`, `boxForm()`'s `brief`). All else is changed on the canvas after.

## Who sets the levels?
- The server. The step carries `preset`, its setup's key; `ws_flow_quick_assist_steps()` takes the instruction and the channel from what was sent and every other setting from the preset as this site and person have it. A box without a preset the person can use is refused.
- "Proposes" at most, and never above the site's "Highest level" (`ws_flow_quick_assist_levels()`). With the site at "Reads" a job that proposes is dimmed; the daily job still reads and reports.
- The assistant is Pinegrap AI, else the first the person may use.

## When is it dimmed, when not there?
- Not there: a role the site leaves the box out for, a role-3 member, somebody who does not read its records.
- Dimmed, by `ws_flow_quick_assist_lacks()`: jobs off or the level at "Reads" (Site Settings, "Assistant jobs in flows"), no assistant, no store, tables not there yet. "Write a post" is dimmed without a place for posts.

## Which setups are there?
- "Have a blog post written every week" and "Have page titles and descriptions proposed" (`content.php`), "Have product texts completed" (`products.php`), "Give the assistant a daily job" (`workspace.php`), "Draft an answer to a message" (`forms.php`: the draft goes into a task, nothing is sent).
- A post is a draft. Who decides is not told on their own that a proposal waits: the card in the report channel says it, the notice comes once the job has ended.

## What is the flow called?
- A flow made from a ready setup is named after it until the person types another name: several start at a time, and "At a time" tells none apart. The Summary's start line says the time.

Tests: `tests/workspace_flow_quick_assist_test.php`.

Related: docs/memory/workspace/workspace-flows-recipe-format.md, docs/memory/workspace/workspace-flows-assist-rules.md
