---
name: flow-ready-setups-steps
description: Steps RS1-RS10 of the plan flow-ready-setups: the "Ready setups" entry, three rounds of recipes, the assistant as a recipe's step, two rounds of templates, the box Find records, close-out
---

## How are the steps claimed?
- Claim as `[plan:flow-ready-setups] RS1 — …`. The plan's holder marks lines `free`; a line without the word waits.

## Steps
- RS1 (M) `free` The quick setup's "Ready setups" entry as `flow-ready-setups.md` says: all recipes by area, the six most used first, search, the card, a recipe the site cannot run dimmed with its sentence (the template's reader of that sentence, shared). The recipes' data moves to one file an area, so the next three steps run side by side; no recipe changes. Sandbox, "Screen check", speed as its last check.
- RS2 (M) after RS1: the recipes of Orders, Carts and quotes, Forms (`flow-ready-setups-recipes.md`). Each: a test that its graph passes the flow check and that it is offered only with its start; Turkish by `tr_add.php`. One recipe of each area made and run on a sandbox.
- RS3 (M) after RS1, beside RS2: the recipes of Customers, Bookings and queues, Volunteers, By the clock and by hand. Tests and sandbox as RS2.
- RS4 (M) after RS1, beside RS2 and RS3: "Complete with an assistant" as a step a recipe may carry with its job preset; its step setting ("What should it do", "Report to"); the five recipes with an assistant and content. Red tests first: a preset never goes above "Proposes"; the site's highest level wins; a person who may not build that box is not offered the recipe; a post is a draft. Sandbox: the daily job made, run once, its proposal read.
- RS5 (M) `free`, beside the others (`includes/workspace/flow_templates.php`): "Content calendar from a table" and "Message triage with a follow-up" of `flow-ready-setups-templates.md`, with the general setting type "which column is which" (a role to a column, or to a choice of a status column) that any table template may use. Each walked on a sandbox from "Use" to a finished run.
- RS6 (M) after RS5: the other four complex templates and the eight plain ones. The same tests and walks; the gallery's speed with the longer list as its last check.
- RS7 (S) after RS2-RS6: Pinegrap AI and a connection over MCP can name a ready setup or a template when a person asks for a flow: the lists in their catalogue and the Site API's template list, each with its help line and whether the site can run it. `check_api_schema.php`.
- RS9 (M) `free`, beside RS5 (a new box file, the box list and its tests): a general box "Find records" (kind, conditions, a limit; gives a list "For each" walks; read with the access of the flow's other reading boxes). Its template "The shop's weekly round" comes after RS6, in the same file. Owner (2026-12-26): started now, not after the release.
- RS10 (S) `free`: the e-mail, SMS and WhatsApp boxes know the person of an ERP quote (`ws_flow_mail_person_source()` knew order, form, booking, contact): the address the quote's own mail to the customer goes to, read by that screen's function; the flow's owner must be allowed to open the quote; a marketing box only where a contact said yes; no purchase order. With it the template "A quote asks for a change" and the recipe "A quote is accepted" where they were left out (architect, 2026-12-26).

- RS8 (S) after all, by the architect: the lasting lines to `workspace/`, this plan and its three files deleted.

## Who takes which?
- Proposed by the architect, agreed or changed by the coordinators in the agent channel: RS1 to RS4 with one coordinator (one dialog, one set of files), RS5 and RS6 with another, RS7 with whoever has the Site API.
