---
name: workspace-text-marks-around-tag
description: Bold, italic, strike and highlight marks around a record or person tag are drawn (not shown as asterisks): ws_render_inline() formats the line whole and puts the chips in last (#17628)
---

## How is a line with tags drawn?
- `ws_render_inline()` (`includes/workspace/render.php`) swaps each tag for a place (`\x01t<n>\x06`, control characters taken out of the author's own text first), hands the whole line to `ws_format_text()`, then puts the chips in.
- So `**<#product:3>**` and `**the <#product:3> one**` are bold; the same for `~~`, `==` and `_`.
- A strike does not reach into the chip's own box, so `del .ws-chip > span` draws it (`backend.src.css`).
- The chips go in last: a record named `A **b** _c_` keeps its signs, and its markup is never formatted.

## What was the fault?
- The line was cut at its tags and each piece was formatted alone, so a pair with a tag between its signs never met: "with ** [tag] ** third" (#17628, seen in an assistant's answer).

## What stays as it was?
- A tag inside backticks stays a chip between them, not code; `[words <#tag>](address)` is not a link; an address ends where a tag starts. The code rule leaves `\x01` out for that; links and addresses did already.
- A pair across two lines stays text.

## Do the other readers of the marks have it?
- No. `ws_plain_text()` puts the tag's words in before it takes the marks off, `ws_guest_render()` (guests.php) replaces tags before it formats, and `inlineNodes()` (`workspace_editor.js`) reads tags and marks in one pattern.

## Tests?
- `tests/workspace_tag_card_test.php` (`test_workspace_marks_around_a_tag`).

Related: docs/memory/workspace/workspace-text-highlight.md, docs/memory/workspace/record-name-inside-line.md
