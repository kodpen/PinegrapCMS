---
name: workspace-flows-ready-list
description: One list of ready setups and flow templates for the Site API, its MCP tool and Pinegrap AI: who is offered which, the short form and one entry's detail, whether the site can run it
---

## How does an assistant name a ready setup or a template? (#21553)
- Asked for a flow, Pinegrap AI (`read_flow` with `ready`) and a connection over MCP (`workspace_flow_templates_list`) look first at what is ready: the setups of "Ready setups" and the gallery's templates, in one list.
- `includes/workspace/flow_ready.php` holds no list and no test of its own. It joins `ws_flow_quick_for()` and `ws_flow_templates_for()`, the readers the Flows screen draws from, so a new recipe or template is in it at once, with the screen's sentence when the site cannot run it.
- Loaded by the call that lists, with `api_flow_ready.php` for the API; never by `bootstrap.php` or `api.php` (a test holds it).

## What does GET /workspace/flow-templates answer?
- Without a parameter, or with `category` or a template's `key` alone: the templates whole, as before.
- With `view=short`, `kind`, `area`, `search`, `limit` or `cursor`: both kinds in one paged list (25 a page), `page.total` its length. A setup's `key` alone gives that setup whole.
- Every row also has `kind` (setup, template), `area` (a key of `ws_flow_quick_areas()`), `asks` (what is left to give, a line each) and `url` (a setup's address on the Flows screen). `graph` is null in the short form, and for a setup whose start or condition value is still to be chosen.
- `asks` of a setup are the sentences of the graph's own check, those the quick setup's Summary shows; of a template, the labels of its setup panel. An amount asked names its currency, and Pinegrap AI reads `amount` beside it (`workspace-flows-amount-currency.md`).

## What if a setup and a template share a key?
- The second is never reached: `ws_flow_ready_ai()` answers the first entry of the key. The template's key was `win_back` like the setup's and is `win_back_steps`. Held by `test_flow_ready_hunt_no_template_has_a_setups_key` (#22474).

## Who is offered what?
- A person: what the screen offers them. A role-3 member gets setups of their own boxes and no template; who builds no flows gets nothing.
- An application, in the one list: only what works with records its scopes read (`ws_flow_ready_records()`: the start's record, what boxes read or count). The older whole list of templates is not narrowed, so no client loses a row.
- A module that is off takes its scopes from every key, so an entry dimmed for the store or the ERP is judged by what the key was granted (`ws_api_flow_ready_granted()`). Symptom before: the full key lost the ERP's template instead of reading "Turn on the ERP module".
- An event the site does not know has no record in the catalogue: its module or area tells the kind.

## What can the assistant do with an entry?
- A setup: name it with its address. The person opens it, fills in what it asks and makes the flow.
- A template: Pinegrap AI's `propose_flow` takes `template`, its key; the draft waits on the card. MCP: `template` in a proposal or in POST /workspace/flows, a draft.
- Neither makes a published flow or turns one on.
- Pinegrap AI runs outside the API, where `api_flows.php` is not loaded: `ws_flow_draft_proposal_row()` requires it. It asked `function_exists()` before and called every template "not offered".
- `ws_flow_ready_ai()` gives at most 20 lines and the areas with their counts (under 5 KB); a search no entry holds whole gives the closest.

Tests: `tests/workspace_flow_ready_test.php`.

Related: docs/memory/workspace/workspace-flows-recipe-format.md, docs/memory/workspace/workspace-flows-api-templates.md, docs/memory/workspace/workspace-flows-template-unusable.md
