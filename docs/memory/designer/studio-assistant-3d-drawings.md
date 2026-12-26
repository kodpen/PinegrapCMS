---
name: studio-assistant-3d-drawings
description: 3D drawings in the Page Design Studio's Assistant tab, by Pinegrap AI and by Claude: guide, draft, its picture, placing it in a picture element, limits, rights, the draft's row on the work list
module: picture_drawing_3d
---

## What can a person ask?
- "Draw this picture again in 3D, the title on the left": a draft is drawn, looked at and laid under the words of a new picture; the page changes when the person presses Apply. Pinegrap AI does it with its tools (`assistant-draw-picture.md`), Claude with its request's routes, since its application has no `files:write`.

## How does Claude do it?
- `GET /workspace/claude/requests/{id}/3d-guide`, `POST …/3d-drafts`, `GET …/3d-drafts/{n}/picture`: the talk's routes (`workspace/assistant-claude-3d-drawings.md`), which serve a Studio request too. The guide's `note` is the Studio's two tools' own text with the routes in place of the tools (`pg_picture_drawing_3d_how()`).
- `POST …/picture` with `node` and `drawing` (d1) in place of `file`; then the url goes into the element with `POST /design/pages/{id}/proposals`. `drawing` for a request asked elsewhere is 422.
- Its brief has one line (`pg_picture_drawing_3d_brief()`), none while no drawing can be made. Before, a Studio brief named the guide for "a design of this talk" and the route then refused it with 409.

## What are the limits and refusals?
- Those of a talk, for both assistants: 6 drafts and 3 placed an answer, counted under the work file's lock, the licence's day, 30 orders a minute; each refusal's code is in `workspace/assistant-claude-3d-drawings.md`.
- A placed drawing whose picture could not be made is given back (`pg_picture_drawing_3d_draw()`).
- No loop and nothing that turns: a picture of a page stands still (422 on `seconds` and `turning`).

## Who may?
- The person who asked has to be able to change the page's design at every call (`pg_design_ai_tools_allowed()`, the page itself). Whoever lost the right meanwhile: the call answers 409 `closed` and the request ends (`request_place.php`); the 3D gate behind it answers 403.

## Which row does a draft have on the work list?
- "Drew a 3D draft", the words of the open canvas's list: done with a tick, refused with an x and "Not done", stopped with the amber pause and "Stopped". Pinegrap AI's guide leaves "Read how a 3D drawing is made"; Claude's reads leave none.
- The row is written as the draft is ordered, with `run`, and ended by the same call (`pg_picture_drawing_3d_begun()`, `_ended()`). While the request runs a line with `run` is not shown: "Working…" stands for it. Once the request ended, `pg_design_ai_work_present()` shows it as stopped after Stop, else as not done.
- A draft still being drawn after both waits keeps its row for the call that asks for it again.
- After Stop nothing more is ordered or laid (`pg_picture_drawing_3d_waited()`), though the assistant's turn goes on. A draft in flight at that moment is drawn and counts in the day's number.

## Not tried
- The real drawing service and a live model (step TH10).

Tests: `tests/studio_claude_drawing3d_test.php`, `tests/api_drawing_3d_test.php`.

Related: docs/memory/designer/assistant-draw-picture.md, docs/memory/designer/designer-assistant-work-list.md, docs/memory/workspace/assistant-claude-3d-drawings.md
