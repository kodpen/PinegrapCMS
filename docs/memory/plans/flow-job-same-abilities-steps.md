---
name: flow-job-same-abilities-steps
description: Steps FJ1-FJ9 of plans/flow-job-same-abilities.md: what each builds for a flow's assistant job, what stays left out of a job and why, what is open
---

## What does FJ1 build?
- `job` in `ws_assistant_window_kinds()` with every ability a job lacks as a row; `ws_assistant_window_starters()` names `ws_assist_job_begin()` under it; `ws_assist_job_tools()` goes through the list's gate.
- Reading at an area's "Reads": read_file and view_image (Files), read_module, read_report, read_site, read_posts and find_post_homes, read_flow and read_flow_runs, list_mail and read_mail_conversation, search_messages, each under the area that holds its records; an ability with no area is read only by who the flow runs for and is named in the job record.
- Left out for good, each with its reason: the look at the screen and the open canvas (nobody's tab stands behind a job), the person's own plans, a message to Kodpen, a voice message, a channel's pins and topic, the Studio's Console, find_screen (nobody follows the link).

## What does FJ2 build?
- The area `makes` and the settings `made_folder_id`, `made_max` in `ws_step_assist_normalize()`; the rows and the two fields of the plan's screens.
- find_photos, draw_picture, draw_canvas, read_canvas, edit_canvas for a job. A file is saved in the box's folder after the upload right of who the flow runs for is checked; the answer names it by an id the job can use later (`m1`, `m2`).
- `ws_assist_made_refusal()` against `made_max` and the day's allowance, logged `stopped` as the change limit is; the card's part "Made"; the job record's lines.
- A made file nobody used stays in its folder and on the card; nothing is deleted when the job ends.

## What does FJ3 build?
- propose_change takes `m1` or a photo's source and id for a picture field: a product's pictures, a record's picture field, a new page's picture, a file's replacement. The gate asks the field's own area, never `makes`.
- A photo is fetched at the apply, with its credit kept as `workspace/assistant-canvas-photos.md` says; a made file refused at the apply leaves the proposal pending with the reason.

## What does FJ4 build?
- read_3d_guide and draw_3d as TH6 gives them to a talk's design, offered only while `pg_drawing_3d_offered()`; a drawing counts as one made thing and on the address's day. While 3D is off the brief carries the one reason sentence.

## What does FJ5 build?
- The area `page_design` beside `page_text` and `page_new`. ask_page_design and the design tools write a proposal as AW3b builds it, stored under the work card; "Applies" applies it at once by the page's own right; a live page (make, read, edit) the same way.
- A design is never changed on the published page before its proposal is applied.
- Cut in three, FJ5a to FJ5c: `flow-job-same-abilities-page-design.md`.

## What does FJ6 build?
- write_document (a made thing, a file in the folder), draft_post under `records`, propose_task and add_task_note under `workspace`, propose_scheduled_action as a proposal a person always decides, propose_bulk_change counted row by row against the box's change limit.
- A video stays left out while the server cannot make it: a job has no tab to draw it. The row says so.

## What does FJ7 build?
- The job's token reaches the same through the Site API and MCP, by the box's areas and at the moment of the call; Claude's brief lists what this job may make. The routes are named in `ws_assistant_claude_routes()`.

## What does FJ8 build?
- The ready flows of `workspace/workspace-flows-assist-ready.md` that write a post or add a product get the area and one sentence in their instruction; Pinegrap AI's catalogue of the box names what a job can make.
- Trial on a sandbox with the stand-ins: a daily flow that writes a post with a cover picture, and one that adds a product with two pictures and a 3D drawing.

## What is open?
- Whether a made picture that no applied change used should go after some days: not built; the owner is asked only if folders fill.
