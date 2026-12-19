---
name: canvas-modern-looks-steps-4
description: Steps ML18-ML21 of plans/canvas-modern-looks.md, content: fourteen new ready designs, the assistant and agents using the new looks, close-out
---

## Which steps are there? (claim as `[plan:canvas-modern-looks] ML18 — …`)
After both lanes of the plan (ML14 and ML15), one step at a time.

- ML18 (M): seven designs in "Start from a design", by the rules of `ui/image-editor-starts-designs.md` (own drawings, words through the strings, Site colours where a design names a role): a grainy gradient poster, a bento product board, a duotone quote, a big-type announcement, a curved badge, a glass card over a photo, a story on colour blobs.
- ML19 (M): seven more: a device mockup for a launch, a collage mood board, a highlighted headline post, an echo title cover, a sale tag, an invitation on paper texture, a story whose title appears word by word.
  - Both steps: a design uses only fields this plan built; a test loads every design through the document check and the model; each is opened on a sandbox and saved once.
- ML20 (M): the assistant and agents. The assistant's `change_canvas` operations (`workspace/assistant-talk-canvas.md`, `ui/image-editor-assistant-steps.md`) and the agents' drawing guide (`workspace/agent-canvas-guide.md`) learn the new fields with their ranges: gradient, blend, texture, shadow, duotone, arc, text fill and effects, marks, layout, device, glass, look.
  - The guide says when each serves (one grainy gradient ground, one accent, big type; glass only over a busy ground) and what a document that must be drawn by the server avoids (`platform/image-server-draw.md`).
  - The Assistant tab's ready prompts gain "Make it more modern". Where the API schema or the MCP text lists a layer's fields they are updated (`tools/check_api_schema.php`).
- ML21 (S): close-out. The PR body names `[NEW] Added gradients, textures, blend modes, text effects, layout grids, device frames and glass to the Artifact Canvas`. `ui/image-editor-overview.md` and `ui/image-editor-content.md` name the looks and the designs; each look's memory file is complete; this plan's files and the fill drawing's folder are deleted (`workflow/drawing-leaves-repo.md`).

## What is left out?
- AI picture generation, illustration sets and anything taken from Canva (`ui/image-editor-content-sources.md`).
- An Imagick port of the looks: a document that uses one waits for a browser.
- A gradient or texture as a photo's canvas fill (the server paints that fill); asked again if wanted.
- Rich text inside one text layer beyond highlight marks (a second font or colour for a word).

Related: docs/memory/plans/canvas-modern-looks.md, docs/memory/ui/image-editor-content.md, docs/memory/workspace/agent-canvas-guide.md
