---
name: look-mark-over-picture
description: A mark laid over a picture: the tokens --pg-media-mark-bg / -fg / -line / -warn / -bad, one value in both themes; the poll's count (#10037) and the picture tiles' marks and tools (#12924)
---

## How is a mark over a picture drawn?
- Its surface, text and hairline are the tokens `--pg-media-mark-bg`, `--pg-media-mark-fg` and `--pg-media-mark-line`, an icon's warning and fault tones `--pg-media-mark-warn` and `--pg-media-mark-bad`, in the token block of `backend.src.css` (`panel-css-tokens.md`): one value for both themes, not `light-dark()`, because a picture does not flip with the theme.
- Not custom properties of the screen's class: `check_look` skips custom properties because they define tokens, and a token lives in the token block.
- Type from the scale (`--pg-text-meta`, `--pg-weight-medium` or `-strong`, tabular figures where the number changes).

## Which parts use it?
- `.ws-poll-picture-count`, the count of a poll's or an agent question's pictures (#10037).
- The picture tiles recipe (#12924, `picture-tiles-card.md`): `.pg-pic-mark` ("Cover", "Small") and the tool bars `.pg-pic-tools` over a tile.

## What was decided?
- Architect (2026-11-17, agent channel message 8559), asked by the worker of #10037 whether the mark should be a shared recipe at once.
- The look itself is the owner's: poll 135 (`workflow/decisions-made-workspace-38.md`).

Related: docs/memory/ui/look-new-parts.md, docs/memory/ui/panel-css-tokens.md
