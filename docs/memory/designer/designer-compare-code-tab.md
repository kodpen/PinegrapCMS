---
name: designer-compare-code-tab
description: Compare's Code tab (the line diff of the two sides' markup): a long line wraps inside the window with its +/- mark at the line's start; the header's title is cut, the tabs and close button stay inside
---

## What does the Code tab show?
- The line diff of the two sides' `generateHTML()` markup (`_sdLineDiffHtml()`), drawn into `.sd-rev-diff` when the tab is first shown; each line is a block `<span>` (`sd-rev-add`, `sd-rev-del`, `sd-rev-ctx`) starting with `+ `, `- ` or two spaces. The window: `designer-compare-look-tab.md`.

## How does a long line show?
- It wraps inside the window (`.sd-rev-diff`: `white-space: pre-wrap; overflow-wrap: anywhere`); a change at the end of a long line is seen without scrolling sideways.
- The continuation is indented past the mark (`padding-left: 2ch; text-indent: -2ch` on the line's span), so `+` / `-` stands alone at the line's start.
- `.sd-rev-body`, `.sd-rev-view`, `.sd-rev-diff` and `.sd-rev-modal` carry `min-width: 0`: a flex item is never narrower than its content otherwise.

## How does the header fit a narrow window?
- The title (`.sd-cmp-title`, "Compare with the live page" or "Revision #n" with the page name or author) is cut with an ellipsis; the icon, the Look / Code tabs and the close button never shrink, so they stay inside at any width. Under 768 px the short title "Compare" shows instead.

## Why?
- Symptom (issue #15261): with `white-space: pre` and no `min-width: 0`, a markup line of a few hundred characters widened the window to the line's width and past the screen; the close button and the foot's "Close" were pushed out to the right and the line's end could not be reached. Fixed by #15264.

Related: docs/memory/designer/designer-compare-look-tab.md, docs/memory/designer/page-revisions-history-panel.md
