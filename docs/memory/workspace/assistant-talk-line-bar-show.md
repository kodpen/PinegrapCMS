---
name: assistant-talk-line-bar-show
description: When an Assistant column talk line's bar (reaction, Reply, Copy) shows and where: the room above the line, no click pinning, tap outside and Escape close it
---

## When does the bar show, and where?
- With a pointer (`@media (hover: hover)`): in a room above the line at its right; every line has `padding-top` of the bar's height (`--pg-icon-button-size-sm` + 8px) instead of a margin, and the bar stands at `top: 0`, so it covers no words of its line or of the line above, at every column width.
- Shown on `:hover`, on the line's `:focus-visible` and while a bar button has keyboard focus (`.pg-assistant-tools:has(:focus-visible)`). Never `:focus-within`: a mouse click focuses the line (a Tab stop) without `:focus-visible`, so a click no longer pins the bar.
- `.is-active` (a tap shows the bar under the line, in flow) only when `matchMedia("(hover: none)")` matches; a tap outside the line or on empty space closes it (a capture click listener on the document).
- Escape on a shown bar hides it (`.is-hushed`) and calls `preventDefault()` so the covering column stays open; focus stays on the line (from a bar button it goes to the line). Shown again once the pointer or the focus has left the line.
- Before #17187 the bar stood at `top: -14px` inside a 10 px gap, covering the answer's first words, and `:focus-within` plus a click's `.is-active` kept it after the pointer left (issue #17185).
- Tests: `test_assistant_panel_line_bar_never_covers_or_pins` in `tests/assistant_panel_test.php`.
