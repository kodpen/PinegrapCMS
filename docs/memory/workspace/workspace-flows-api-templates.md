---
name: workspace-flows-api-templates
description: Flow templates over the external API (A6, #2298): GET /workspace/flow-templates, POST /workspace/flows with template and answers, what is checked, what never happens (publish)
---

## What does the listing give?
- `GET /workspace/flow-templates` (`ws_api_flow_templates_list()`, a read MCP tool): `ws_flow_templates_for($viewer)`, the canvas gallery's list filled for the owner of the application (their e-mail, site, counts). Nobody who may not schedule (`ws_can_schedule()`) gets any: the fill is null for them. `key` or `category` reads one template or one group (#14915). With the ready setups in one paged, searched list: [[workspace-flows-ready-list]].
- Per template (`ws_api_flow_template_present()`): key, category, title, help, start, boxes, threads, settings (the types only: channel, person, time, url, address, text, table, page, group, subject, day, form, cells, roles), graph (`ws_flow_graph_present(…, true)`).
- `roles` lists what the setup asks of the table: key, label, types, of (`workspace-flows-template-roles.md`).
- Icon and motion stay canvas-only. Templates saved on the site come too, category `saved` (`workspace-flows-template-saved.md`). Each carries `usable`, `unusable_code`, `unusable_reason` (`workspace-flows-template-unusable.md`).

## How is a draft made from one?
- `POST /workspace/flows` takes `template` (a key) and `answers` (object, setting type => value). `ws_api_flow_from_template()` (pure) builds the input before `ws_flow_save_check()`, so a dry run meets the same refusals.
- Without `answers` the boxes keep the template's own values (as Close on the setup panel). With them every setting must pass `ws_flow_template_answers_check()`; a refusal is 422 on `answers.<type>`.
- An answered table the person does not reach as far as the boxes need (`ws_flow_template_table_refusal()`, the panel's setup check, read through a `$reach` callback of `ws_wtable_access()`) is 403 forbidden, field `answers.table`; without answers the template's own table is kept unchecked, as Close does. Values go in through `ws_flow_template_apply()`.
- `name` is optional with a template (its title); still required without one (`ws_flow_save_check()`: "A flow needs a name.").
- A key not offered, or `nodes`/`edges`/`notes` beside `template`: 422 on `template`. A template listed with `usable` false: 422 on `template` with its `unusable_reason` (`workspace-flows-template-unusable.md`). A caller who may not build flows skips the template step and meets the save check's 403.

## What does it never do?
- Publish: the setup panel's "Publish now" stays the person's own session (#1708 rule, `workflow/decisions-made-product.md`). Rights on the channel and people are checked at publish.

## How is it tested?
- `tests/workspace_flow_api_templates_test.php`.
