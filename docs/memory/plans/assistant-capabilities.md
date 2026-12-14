---
name: assistant-capabilities
description: Plan (owner 2026-12-14), not before plan assistant-talk's AT7 has landed: what the assistant does in the talk: a job's leave, the screen, pictures, the Artifact Canvas, video; steps AC1-AC8
priority: 6
---

## What is it for?
- Owner (2026-12-14, `workflow/decisions-made-product-234.md`): "tasarım stüdyosu ve artifact canvas ta tam denetim istiyorum", work done with the asker's own rights and leave, and what it makes offered in the talk as something to open, save or send.
- It builds on plan `assistant-talk`: the talk, its cards and its places exist when a step here starts. The architect takes "not before" out of this file's description when AT7 has landed; no step is claimed until then.
- Rules of every step: `assistant-talk-rules.md`. Boards: `assistant-talk-drawing.md`.

## What exists already, and what is missing?
- Exists, reading: the reading tools and `read_report` under the asker's rights (`workspace/workspace-ai-reading-tools.md`, `workspace-ai-read-report.md`).
- Exists, changing: a change proposed as a card and applied through `ws_change_apply()`; a job's change written at once and undone on its card, with the tiers that say what cannot be undone (`workspace/workspace-flows-assist-applies.md`, `agent-risk-tiers.md`).
- Exists, making: the Studio's tools, its Console by permission and `draw_picture` for Pinegrap AI (`designer/designer-assistant-overview.md`); an agent's canvas through the API (`workspace/agent-canvas-overview.md`); a video drawn by the server where the host has ffmpeg (`platform/ffmpeg-host.md`).
- Missing: a leave for one job in a talk; the assistant knowing the screen it is asked on beyond a tag; `draw_picture` for Claude; any assistant in the Artifact Canvas; a card for a video or a document; a piece drawn in the background by whichever panel tab is open.

## Where is each step written?
- `assistant-capabilities-job.md` (AC1), `assistant-capabilities-screen.md` (AC2, AC3), `assistant-capabilities-canvas.md` (AC4, AC5), `assistant-capabilities-make.md` (AC6, AC7, AC8).
- The steps run one after the other: each waits for the one before it.

## Steps (claim as `[plan:assistant-capabilities] AC<n> — <topic>`)
- AC1 (M) Leave for a job: the card that asks, "For this job", "This time" and "No", changes of the job applied as they come, what always asks, the leave taken back.

- AC2 (M) The screen it is asked on: the brief's block for the screen or record, figures of one page and of the site's visitors, in the panel and in the Studio.

- AC3 (M) Pictures in the talk: `draw_picture` for Claude, the picture's card in the panel and the Workspace, a picture carried by a proposed record.

- AC4 (M) The Artifact Canvas's Assistant tab: the tab holder of the right panel, the talk in it, the scope "Selection" or "Canvas".

- AC5 (M) The assistant's tools on the open canvas: each step applied as one undo step, the line under the work list, nothing saved until Save.

- AC6 (M) Pieces drawn in the background: the server where it can, else an open panel tab; the work list's progress lines.

- AC7 (M) The video's and the document's cards: Open, Send to channel, Draw again; Save as note.

- AC8 (S) Close-out, by the architect: the overview file, the `[NEW]` line, the drawings out of the repository, both plans' files deleted.

## Open questions (asked when the step is claimed)
- AC1: if marking a change applied under a leave needs a new value of `ws_ai_changes.applied_by_kind`, that is a schema question; ask before writing it.
