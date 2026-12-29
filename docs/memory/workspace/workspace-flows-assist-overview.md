---
name: workspace-flows-assist-overview
description: Start file of the flow box "Complete with an assistant" (kind assist): what it is, the decisions that bind it, its parts by their labels, which memory file holds what, how a part is added
---

## What is it?
- A flow box: on a schedule or an event an assistant (Pinegrap AI, Claude, a model assistant, an app agent, an MCP agent) does a job over one record or a list of the site's content: page words, records, translations, comments, redirects, forms, pages, products. Its changes are proposed on a work card or, at "Applies", written at once with undo.
- The flow goes on by the job's outcome arrow (Made changes, Nothing to do, Has a question, Left unfinished, Rejected, Failed) with its values (summary, titles, counts).

## What binds it?
- The owner's decisions: `workflow/decisions-made-workspace-63.md` (proposes by default; writes as far as the box's permission goes; a safeguard is a setting, never a wall; the schema approved).
- The rules every change keeps (one gate, the run's actor's rights, data marked as data, a refusal is a log line): `workspace-flows-assist-rules.md`.

## Which file holds what?
- The box, its settings, outcomes, outputs, tables: `workspace-flows-assist-box.md`. Jobs (start, gate, brief, tools, settling): `-jobs.md`; over a list: `-list.md`; the API and MCP job token: `-job-scope.md`.
- Permissions tab (areas, levels, presets, narrowing, "Do not touch", the gate's eight lines): `-areas.md`; the areas' keys and kinds: `-area-keys.md`; "Applies" and tier 3: `-applies.md`.
- Limits and approval tab: `-limits.md`; who decides and "When the time ends": `-deciders.md`, one who may not read: `-deciders-unread.md`; "If the job before is still running": `-queue.md`; stopping: `-stop.md`.
- Assistants: Claude `-claude.md`, `-claude-end.md`, `-tools-api.md`; app agents and MCP agents `-agents.md`, `-agents-mcp.md`; "If it does not answer" `-fallback.md`; "Second pair of eyes" `-second.md`.
- The work card: `-card.md`; who is told its words: `-told.md`; questions and replies: `-answers.md`; "See the difference": `-diff.md`; the job record in the run view: `-record.md`; working notes and "Add to memory": `-notes.md`.
- Areas' own parts: translations `-translations.md`; page text and review dates `-page-text.md`; comments, SEO problems, redirects `-upkeep.md`; new forms `-form-new.md`; new pages and "May publish" `-page-new.md`; page designs `-page-design.md`, live pages `-live-page.md`; new records and products `-record-new.md`.
- All its abilities: `-abilities.md`. What it reads beside records: `-reading.md`; what it makes: `-made.md`, in 3D `-3d.md`; tasks, scheduled actions, drafted posts: `-work.md`; many records at once: `-bulk.md`; a picture on a record: `-picture.md`, `-picture-fields.md`.
- Instruction helpers: ready instructions and the nine ready flows `-ready.md`; the checklist `-checks.md`; outside sources `-outside.md`.
- "Try": `-trial.md`, `-trial-guard.md`. Site Settings card "Assistant jobs in flows": `-site-card.md`; its keys: `-site.md`. The pictures: `-drawing.md`.

## Where is the code?
- `includes/workspace/flow_assist_box.php` (the box), `assist_jobs.php`, `assist_areas.php`, `assist_list.php`, `assist_card.php`, `assist_diff.php`, `assist_site.php` and the other `assist_*.php` modules each file above names; scripts `assets/js/workspace_flow_assist*.js`; CSS `backend_ws_assist.src.css`.

## How is a new part added?
- A new area: a row in `ws_assist_area_rows()` with its change kinds of `ws_change_types()` (the change written through `changes.php`), its tool row and `case` after `propose_change`'s, its drawer form in `assist_diff.php`, its line in `-area-keys.md`.
- A new list source: `-list.md`'s registry. A new box setting: `ws_step_assist_normalize()` with a default that keeps older boxes as they ran, and every place `workspace-flows-adding.md` names.
- A changed screen part: its picture first (`-drawing.md`).

Related: docs/memory/workspace/workspace-flows-assist-box.md, docs/memory/workspace/workspace-flows-adding.md
