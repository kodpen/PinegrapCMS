---
name: bug-hunt-areas-flow-templates-assist-changes
description: Bug hunt 2026-12-08 of the assistant box's ready instructions, the nine "Ready flows with an assistant" templates and workspace.flow.changed: what was read, the two fixes, issue #14487
---

## What was read?
- `includes/workspace/flow_templates_assist.php` and `flow_change_events.php` with their tests; read only: `flow_assist_box.php`, `assist_areas.php`, `assist_list.php`, `assist_upkeep.php`, `assist_agents.php`, `flows.php` (save, publish, pause, bin), `flow_versions.php` (resume), `scheduled_convert.php`, `assets/js/workspace_flow_assist_ready.js`, the `content.review_due` payload and the Turkish texts of the templates.

## What was fixed?
- "Page review day" (`assist_page_review`): `content.review_due` comes for collection records too, but the box proposed only in Page text and Review dates, so a record's job could not propose its words. It now proposes in Blog and collection records as well (`workspace-flows-assist-ready.md`).
- `workspace.flow.changed`: a publish racing a delete announced `published` for a binned flow after its `deleted`. `ws_flow_change_told()` lets a binned row tell only `deleted` (`workspace-flow-changed-event.md`).

## What was left, and why?
- #14487: the e-mail campaign profile switch (`campaign_profile_switch.php`) announces `made` for a draft it deletes when the publish is refused; whether that conversion is announced at all needs a call, and the file is outside the hunt.
- The hourly "Reply drafts for comments" is skipped while a job waits on decisions (Skip, up to the 24 h decision time): the box's own overlap rule, not a template fault.
- Read clean: the offer rules (no assistant, jobs off, "Reads" ceiling, sources, products, the review event), the ready menu's replace question, the body and words rule of the event, each move announced once, the scheduled conversion kept quiet.
