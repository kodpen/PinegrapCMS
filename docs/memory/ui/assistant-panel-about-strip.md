---
name: assistant-panel-about-strip
description: The Assistant column's About strip ("Asking about"): its own height above the talk, the bottom edge, three lines with More / Less, the overlap of #16869 and its cause
module: assistant_panel
---

## How is the strip laid out?
- `.pg-assistant-about` is a flex item (`flex: none`) between the Context row and the talk's scroller `.pg-assistant-talk` (`flex: 1`), so the talk always starts at the strip's bottom edge, at any width and line count. No height or offset is set by script.
- It ends with 8 px of room and an inset bottom line (`box-shadow: inset 0 -1px 0 var(--pg-border-color)`), as the head does. The tag "Asking about" and Remove keep to the first line (`align-items: flex-start`).
- Drawn by `drawAbout()` in `assets/js/pg_assistant_talk.js`, so the panel column, the image editor's Assistant tab and the Design examples' talk sample share it.

## What happens with a long line?
- The words (`.pg-assistant-about-name`) fold to three lines (`.is-clamped`, `-webkit-line-clamp: 3`). Under them the look's `.pg-gather-toggle` reads "More" with a chevron, and "Less" when it is open (`aria-expanded`, `aria-controls` on the name). The words are `about_more` / `about_less` of `pg_assistant_panel_words()`.
- `fold()` measures the folded name (`scrollHeight > clientHeight + 1`); the toggle shows only when the words pass three lines. It runs again on a window resize and on `resume()` (a column shut while it was drawn measured nothing). Open or folded is kept while the strip is redrawn as the field gets focus.
- A talk read at its newest line stays there when the strip grows or shrinks (`keepFoot()`), and when anything else takes its room (a waiting file, a reply, a field of several lines, "Watching this screen"): `holdFoot()` watches the scroller's own height (#24403).

## What was the fault of #16869?
- Symptom (2026-12-19, seen at 1440 and 390): a list screen whose line wrapped to two to four lines seemed to lie over the top of the talk; the first lines sat under the strip.
- Cause: not a fixed height or an offset. The strip had `padding-bottom: 0` and no edge, so its last line of text ended at the very pixel where the scroller began. A talk opened at its newest line is scrolled, and the cut bubbles ran flush under the strip's words, which read as an overlap. The strip also grew without a limit.
- Fix (PR #16873): bottom room and edge, first-line alignment, three lines with More / Less. Test: `test_assistant_panel_about_strip_takes_its_own_height` in `tests/assistant_panel_test.php`.

Related: docs/memory/ui/assistant-panel.md, docs/memory/ui/assistant-panel-hunt.md, docs/memory/ui/assistant-panel-screen.md
