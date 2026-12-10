---
name: mcp-form-guidance
description: What MCP tells a model before it writes a form record: form tool guidance, the pinegrap://forms/{id}/fields resource, the blog_post prompt's road in order, the guide's forms road
---

## What do the form tools say beyond their route's description?
- `pg_mcp_tool_guidance()` (`includes/mcp/tools.php`) appends a line to `forms_submission_create` and `forms_submission_update`: an answer goes by the field name as `forms_fields` (or the resource) lists the fields, a choice answer is one of its option values, a `rich_text` field keeps only what its `html_allowed` lists (never `class`) up to `max_length`.
- It describes and never directs (the directory refuses a description that tells the model how to behave, `claude-connector-tool-run.md`). That line also says a dry run's `removed` lists what would be cut (`api-form-rich-text-in.md`). It is kept short: with the create route's description it sits near the 600-character tool description budget (`mcp_tool_budget_test.php`). `forms_get` points at `forms_fields`.
- These lines are `pg_mcp_tool_guidance_own()`; the guide's "Guide: <topic>." follows them (`agent-guide-engine.md`).
- MCP only: the OpenAPI document keeps the route's description. It sits in the MCP layer so the forms route rows stay as the forms steps write them.

## Which resource reads a form's fields?
- `pinegrap://forms/{id}/fields` (`form_fields` in `pg_mcp_resource_kinds()`) over `forms.fields` (GET /forms/{id}/fields, `forms:read`), with every rule of `mcp-resources-prompts.md`. The route test there reads `api_schema()` beside the Workspace routes.

## What does blog_post do?
- Arguments: `form_id` (required id), `topic` (optional text). Offered when the caller may read `form_fields` and `forms.get`, `forms.record_view` and `forms.submission_create` are among its tools (the kind's `tools` list, checked by `pg_mcp_prompt_is_offered()` through `pg_mcp_prompt_offers()`).
- It embeds the fields resource when the route answers the caller (as channel_summary embeds the context).
- The text tells the road in numbered order (FP6): 1 `forms_get` (`is_collection`, `record_url_pattern`, `framework`); 2 the fields (role, format, multiple, upload limits, option values, a status option's `publishes`, `html_allowed`, `max_length`).
- 3 `forms_record_view` (parts in drawn order, `heading_level`, the cover's width and ratio, the body's width, `live_when`); 4 pictures by `files_create` with `form_id`, the cover with `field` and `{name, file_id}`; 5 the record; 6 `dry_run` true, then for real, as a draft unless the person asked to publish; 7 tell the person `visible`, `preview_url`/`preview_kind`, `url` and what `removed` lists.
- Then "Do not": no class attribute or framework classes, no picture from another host, no `h1` in the body (the record page draws the title as the heading), no publishing on its own. `files_create` and `forms_submission_reply` (a reply e-mails at once, `dry_run` first, only when asked) are named only when the caller holds them. Ends with `pg_mcp_prompt_rules_text()` (`pg_ai_prompt_rules('assistant')`). Without `files_create` step 4 says to leave the pictures and the cover out and say so.

## What does the guide's forms topic say?
- Section `writes` ("Writing a record, in order", `includes/fn/agent_guide_forms.php`) carries the same seven steps and the reply line; `mistakes` adds the `h1` and publishing on one's own. 3,552 bytes with every module on (limit 4,096, `agent-guide-engine.md`).

## How is a text argument checked?
- An argument with `'kind' => 'text'` is the person's words: control characters become spaces, trimmed, 1 to `pg_mcp_prompt_text_max()` (500) characters, else -32602 "Invalid argument: topic must be text of 1 to 500 characters." (never cut). Empty or null is "not given". Every other argument is an id.

## Where is it tested?
- `tests/mcp_blog_post_test.php`: the order of the road, each named tool held by the caller, the forms topic's order and size. What no unit test reaches, run from Claude Desktop: `mcp-form-posting-trial.md`.
