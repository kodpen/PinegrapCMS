---
name: workspace-flows-assist-abilities
description: What a flow's assistant can do beside changing records (pictures, 3D, documents, page designs, live pages, tasks), under which area, what a job never gets and why
---

## Why can a flow's assistant do what an assistant window can?
- Owner (2026-12-25, `workflow/decisions-made-product-384.md`): a daily job that writes a post or adds a product needs a picture, a design or a page change. So a job is one more kind of window, `job` (`assistant-windows-list.md`), each ability behind the box's permissions.

## Which ability stands under which area?
| Ability | Area | File |
|---|---|---|
| Free photos, pictures, canvas designs, 3D drawings, documents | Pictures and designs | `-made.md`, `-3d.md`, `-work.md`; a server that cannot draw: `-makes-server.md` |
| A made picture on a record | the record's own area | `-picture.md`, `-picture-fields.md` |
| A page's design, a live page | Page design | `-page-design.md`, `-live-page.md` |
| A task, a note on one, a scheduled action | Workspace | `-work.md` |
| A post's draft | the area of what it makes | `-work.md` |
| One change over many records | each record's own area | `-bulk.md` |
| Readings: reports, modules, mail, messages, files, flows | the area that holds them | `-reading.md` |

(Files begin with `workspace-flows-assist`.) Claude and an app agent run the same tools: `-tools-api.md`.

## What holds for all of them?
- Nobody sits at a job. What it makes is a file or a proposal under the work card, and no press of a person is stood in for: a scheduled action and a bulk change wait for a person at every level.
- Every tool asks `ws_assist_gate()` first, in the name of the person the flow runs for. "Made things a run" (5, 1 to 20) counts pictures, designs, documents, live pages and drafted posts together, not a photo that was found.
- No schema of its own: settings in the step's `config`, files in Files, proposals in `ws_ai_changes` and `design_proposals`.
- The first step of a job stays small: a new tool comes by the job's words or `load_tools` (`workspace-ai-step-size.md`), and a test holds the size.

## What does a job never get, and why?
- The look at the screen and the open canvas: nobody's tab stands behind it. A video: the site needs an open tab to draw one.
- The person's own plans, a message to Kodpen, a voice message, a channel's pins and topic, a link to a screen: they are for a person who reads along. The Studio's Console.
- Each is a line with its reason in `ws_assistant_window_kinds()`; the Site keeper's further ones are in `ws_keeper_tools_not()`.

## Where does a new tool of a job have to be named?
- Its area and gate, `ws_assist_trial_tool_kinds()` and, when it makes something, `ws_assist_trial_would()`; `ws_assist_told_reads()`; `ws_outside_words_inside()`; the keeper's gate and proof tests. A test is red for each that is forgotten.

## What was left open?
- Two lines of the list are owed: a job cannot read a page as a visitor meets it, nor many records apart (`read_aside`).
- A made picture no applied change used stays in its folder. Nothing deletes it; the owner is asked only if folders fill.

Related: docs/memory/workspace/workspace-flows-assist-overview.md, docs/memory/workspace/assistant-windows-list.md
