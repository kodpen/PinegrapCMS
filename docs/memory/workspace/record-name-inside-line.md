---
name: record-name-inside-line
description: A long record name in a talk (tag, tag card, link button, proposal card) is cut at the line's end and never scrolls the talk sideways; whole in the title and on keyboard focus (#17620)
---

## What is the rule?
- Wherever a talk is drawn (the Assistant column, an assistant's talk in the Workspace, a channel, its discussion panel), a record's name takes at most its line: the icon stays, the name ends in an ellipsis, a short name stands as it is.
- The whole name is the element's `title`, first: a tag says "name · line · status" (`ws_chip_html()`), a lone tag's card its name (`ws_tag_card_html()`), a link button its text (`links()` in `assets/js/pg_assistant_cards.js`).
- A browser shows no `title` on keyboard focus, so with `:focus-visible` the name wraps whole in place, by the stylesheet alone.

## What was the fault?
- The proposal's card (`.pg-assistant-card`) and the work list (`.pg-assistant-steps`) are grids with no column given: the automatic column grew to the longest `nowrap` name, although `.ws-chip` says `max-width: 100%` (a percentage does not count while the column's own width is worked out). Now `grid-template-columns: minmax(0, 1fr)`, and the title's words are a flex item with `min-width: 0`.
- The link buttons under an answer (`.pg-assistant-links > .pg-button`) had no `max-width`, and their name was a bare text node, which an ellipsis cannot cut: it stands in a `span` now.
- Symptom: the column's talk was 506 px wide in 345 (1440 px window) and in 390 (phone), with a horizontal scrollbar.

## What else was fixed with it?
- A person's own line that is one tag alone draws the card in their bubble: its name took the bubble's white ink on the card's white surface and could not be read (`.pg-assistant-me a` now leaves `.ws-tag-card-head` out). Outside the Workspace the card had no radius (`--ws-radius-sm` is set only there); it falls back to `--pg-radius-sm`.

## What was right already?
- A tag inside a line, a list or a quoted line, a reply's box, a long unbroken word, a long web address, a channel's own change cards, a file's name. A wide table scrolls in its own frame (`.ws-table-wrap`), not the talk.

## What does a new part need?
- A grid that can hold a tag: `minmax(0, 1fr)`; a flex item that can hold one: `min-width: 0`.

## Tests?
- `tests/workspace_narrow_column_test.php`, `tests/workspace_tag_card_test.php`.

Related: docs/memory/workspace/message-parts-narrow-column.md, docs/memory/ui/assistant-panel-cards.md
