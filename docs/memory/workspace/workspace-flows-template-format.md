---
name: workspace-flows-template-format
description: Flow templates (G1 #2161, flow_templates.php): format, the scheduled templates that came over or wait, the gallery
---

## Where is it?
- `includes/workspace/flow_templates.php`: `ws_flow_templates($fill)` (pure; texts: `ws_flow_templates_specs()`), `ws_flow_template_build()`, `ws_flow_template_categories()` (team, site, sales), `ws_flow_template_setting_types()`. Tests `tests/workspace_flow_templates_test.php`.
- Served in `ws_flow_js_config()` (mode flows, builders only) as `templates` and `template_categories`, filled for the viewer: me, channel 0, site and e-mail of `ws_scheduled_js_config()`, the counts they may read, recap_ai, join, events (`ws_flow_templates_for()`); the API lists them too (`workspace-flows-api-templates.md`).

## What is a template?
- key (the scheduled template's, or its own), category, title, help (one line), icon, start (kind of the first box), graph (`ws_flow_graph_normalize()` shape, boxes in columns of 256, follow-ups stacked 112 apart), boxes, threads (count of `{{node.ID.FIELD}}` in its configs), settings `[{type, targets: [[node, key], …]}]` (a box spec gives `setting` [type, key] or `settings`, a list, as the approval box: channel and people).
- Setting types: channel (id), person (id list), time (HH:MM), url, address, table, form, cells, roles (`workspace-flows-template-roles.md`), text (the words of `channel_message`'s post box, `workspace-scheduling-one-place.md`); the setup panel asks them (`workspace-flows-template-setup.md`). Each template also carries `motion`.

## Which came over, and how?
- From the form's ready ones (`saTemplates()`, removed in R3a): task_mail, morning, digest, uptime, ssl, overdue, stock, invoices, monthly. Titles and texts are the same `sa_tpl_*` sentences.
- "when" → a schedule box, each condition → a condition box (yes arrow), the step → its step box (task → `task_open`), a follow-up → a box on the failed arrow. Text sent to the channel open, else a notify to the person (the gallery has no channel: notify).
- A follow-up's `{{result}}` becomes `{{node.check.text}}`: a flow fills no `{{result}}`, the box's sentence is the same text.
- A template needing a count the person cannot read is left out (digest one of its counts, the rest theirs); one the site lacks is listed dimmed (`workspace-flows-template-unusable.md`).
- welcome and the event ones of workspace_events.js (merge plan R1): a `join` start (0: any public channel) posting in the channel joined (-1), only with `join`; order_event, form_event, stock_event, overdue_event, approval_event an `event` start, each only when its event is in `events` (`ws_events_js_config()` list); titles as `ws_events_js_strings()`.
- Event templates with a wait, an approval or a follow-up: `workspace-flows-template-events.md`.

## Which day does a start box get?
- A day of the site's calendar, as the scheduler reads date + time: from `today` (`date('Y-m-d')`) at noon in UTC (`DateTimeImmutable`). `strtotime('next monday')` in PHP's zone gave the Sunday before (#2230).

## Which language?
- What goes to a customer: the site's own ([[workspace-flows-recipe-format]]).

## Which are saved on the site?
- Staff-saved ones, category `saved`, key `site_<id>`: `workspace-flows-template-saved.md`.

## What is left of the templates?
- Export/import (G4; #2416). AI start: `workspace-flow-ai-start.md`.

## Which are a flow's own?
- new_customer, quote_approval, text_review (G3): `workspace-flows-template-flow-only.md`.

## Which came over last?
- forms, orders and chain (R1b): `workspace-flows-template-last-day.md`.

## How does the canvas use it?
- "New flow" opens `showGallery(null)`: Empty canvas, the assistant's card, the cards by category; Use creates a flow named after the template.
- The box list shows "Start from a template" while the flow has no boxes; Use opens that flow again and places the graph (a flow that got boxes meanwhile gets a new flow instead), saved as any change; then the motion and the setup panel (`workspace-flows-template-setup.md`).
