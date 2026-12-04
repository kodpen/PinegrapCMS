---
name: flows-assist-box-areas
description: Plan flows-assist-box: the twelve areas of the Permissions tab (key, label, change kinds, the step that opens each), the four levels and the order the gate decides in
---

## What is an area?
- A row of the Permissions tab: a group of change kinds of the catalogue (`ws_change_types()`) under one level. Registry `ws_assist_areas()` in `includes/workspace/assist_areas.php` (AB8): key, label, help line, kinds and actions, ready or not, what it is narrowed by.
- The tab lists only ready areas; the step named below marks its area ready once its tool and change kind exist. A kind in no area is read with the actor's right and never changed by a job.

## Which areas?
- `page_info` "Page information": `page` update (title, description, search). Ready with AB8.
- `page_text` "Page text": the words of a page (`designer/design-replace-text.md`). AB15.
- `page_new` "New page": a page made as a draft. AB26.
- `records` "Blog and collection records": `form` update (AB8), a new record (AB27). Narrowed to forms.
- `form_new` "Creating forms and fields". AB25.
- `translations` "Translations". AB14. Narrowed to languages.
- `comments` "Comments": answer, publish, hide. AB16.
- `redirects` "Redirects". AB16.
- `files` "Files": `file` of the catalogue. AB8.
- `products` "Products and stock": `product`, `stock`, `product_group`, `variant_set`, `offer` update (AB8), a new product (AB27).
- `review_dates` "Review dates". AB15.
- `workspace` "Workspace": `task`, `task_note`, `note`, `calendar_event`. AB8.
- `page_info`, `page_text` and `page_new` are narrowed to a page folder.

## Which levels?
- `off` (the job does not see the area), `read`, `propose` (the change waits on the work card), `apply` (written at once with its journal line, AB9). Labels "Off", "Reads", "Proposes", "Applies".
- Presets set every row: "Reads only"; "Content editor" (page and record areas, translations and comments propose, the rest read); "Full" (every ready area at the site's highest level); "Custom" once a row is changed by hand.
- A box saved before AB8 has no `areas` key: `ws_step_assist_normalize()` gives it `page_info` and `records` at `propose` and the rest at `read`, as Phase 1's gate did. Owner (2026-12-03): the default level is "Proposes".

## In which order does the gate decide?
- `ws_assist_gate($job, $type, $action, $id)` answers `off`, `read`, `propose` or `apply`; each line below can only lower the answer of the line before.
- One: the run's actor cannot read the record: `off`; cannot change it (`ws_change_allowed()`): `read` at most.
- Two: the record is in "Do not touch" (the site's list or the box's): `read` at most.
- Three: the area's level in the box.
- Four: narrowing: outside the chosen forms, folder or languages the area is `read`.
- Five: the site's highest level (`ws_assist_site_settings()`, AB7).
- Six: a change of tier 3 (`workspace/agent-risk-tiers.md`: a deletion, a money field, an order's status) is refused unless the box's "Changes that cannot be undone" is on, and is applied at once only if the site's is on too; otherwise it is proposed (AB9).
- Seven: publishing is `propose` at most unless "May publish" is on (AB26).
- Eight: `apply` outside "Hours changes may be applied" is `propose` (AB10).
- A tool that gets less than it needs writes the log line "Outside its permission" and goes on with the next record.

## Where are the settings kept?
- In the box's settings: `areas` {key: level}, `scope` {key: {forms, folder, languages}}, `never` [{type, id}], `tier3`, `publish`.
- On the site: `config.ws_assist_settings` (JSON, AB7; its card is AB11).
