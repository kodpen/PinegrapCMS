---
name: workspace-flows-assist-made
description: What the assistant job of a flow box makes (photos, a picture, a canvas design, a document): its area, folder and limit, the ids m1 m2, the part "Made" on the card and who sees a made file
---

## What can a flow's assistant job make?
- A drawn picture (draw_picture) and a canvas design (draw_canvas), saved in Files in the name of the person the flow runs for; it searches free photos (find_photos) and reads and changes what it made (read_canvas, edit_canvas); 3D: `-3d.md`. A document (write_document) is a Markdown file named by its title. Code: `includes/workspace/assist_making.php`, tests `tests/workspace_assist_making_test.php` (#21412).
- Pinegrap AI, the model assistants, and Claude and app agents by the job's token (`-tools-api.md`).
- The tools come by the instruction's words or `load_tools`, as the reading ones do (`workspace-flows-assist-reading.md`).

## Which settings, and where?
- Area `makes` "Pictures and designs" on the Permissions tab: Off or Makes (stored `off` / `propose`). "Content editor" and "Full access" have Makes, "Reads only" Off; a box saved before keeps what its preset means.
- "Save what it makes in" (`made_folder_id`, 0 = the report channel's folder) and "Made things a run" (`made_max` 5, 1 to 20) stand in the Report group of the tab "Limits and approval", under Report to. All live in the step's `config`.
- A public folder and the Workspace's own folders are neither offered nor accepted: nothing made is public by itself. A folder opened to visitors after the box was saved is refused as the file is written: nothing is saved and the card says why (`ws_assist_card_unsaved()`), also where "No card when there is nothing to do" is on.

## Who is asked, in which order?
- `ws_assist_gate()` for the area first, then the tokens (the day, the job's budget), `made_max`, and the person's upload right on the folder: before drawing and again as the file is written. A missing function refuses.
- A limit logs `stopped` (why `made`, `budget`, `tokens`), a closed folder `refused`; the model is answered in words.
- A photo search, a chosen photo and a change of a made design do not count in `made_max`; a live page (`-live-page.md`) and a drafted post (`-work.md`) do.

## How is nothing made twice?
- The job's `config.made` holds each thing with its key (request and place), a sum of what was asked and a token. The place is reserved before the drawing; the same ask answers with the thing already there, and a worker that lost its place throws its file away.
- "Try again" of a failed box writes a new job of the same run and step, which takes the list along.
- A made thing stays in its folder when the job ends (the Site keeper's unused picture does not: `site-keeper-unused-picture.md`). Only a photo downloaded for an edit that then failed is removed again.

## What does the card show?
- The part "Made" above the proposals, drawn for each reader: thumbnail, name, kind, "Open in Artifact Canvas" where they may edit the folder, else "Open it". Who may not open the file reads "A picture" and "You may not open its folder.", with no name and no address in the page.
- A job that only made things ends `changed`, with the pill "Made".

## What is refused?
- A picture or design this server cannot draw (`platform/image-server-draw.md`): nobody's browser stands behind a job. The refusal names the layer and the part; nothing is saved or counted. Where it draws nothing the tools are not offered: `workspace-flows-assist-makes-server.md`.
- An Unsplash photo (only a browser draws it), a file of Files unless the box's area Files is on, a table's rows while its area Workspace is Off, a design somebody moved to another folder.
- A trial holds the makers and makes nothing; the second pair of eyes has none of them.

Related: docs/memory/workspace/workspace-flows-assist-picture.md, docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/workspace/workspace-flows-assist-reading.md, docs/memory/workspace/workspace-flows-assist-card.md
