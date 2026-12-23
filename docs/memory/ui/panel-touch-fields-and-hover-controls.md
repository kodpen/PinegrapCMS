---
name: panel-touch-fields-and-hover-controls
description: Panel on a touch screen: native fields 16px in an unchanged box, hover controls drawn at rest; when the Planning Board bar and a Board card last line wrap
---

# Fields and hover controls of the panel under a finger

## What size are the panel's fields on a touch screen?

`--pg-text-field-touch` (16px): iOS zooms the page in on a tap of a smaller
field. Two blocks of `backend.src.css` under `@media (pointer: coarse)`: one
for the toolbars and lists (`list-screen-phone.md`), one right after it for
`.pg-input` (also as a box around a field), `.form-control`, `.form-ghost`,
`.pg-pfield-input` and every native field inside `.pg-settings-body` /
`#pg_settings_sections`.

## Why does the second block name the settings pane twice?

The 32px row field of a settings pane (`… .pg-input:not(textarea, .drawer *)`)
weighs an id and two classes, so a rule for the pane's fields needs
`.pg-input` again to outrank it. A new field rule heavier than that needs its
own line in the touch block.

## Why is the line height 1.25 there?

16px at the usual 1.5 is 24px and grew the 32px row fields to 36px. 1.25 is
20px, the height of the line at 14px, so every box keeps its height. A
textarea keeps its own line height and grows by its rows.

## Which fields stay smaller?

Read-only values to copy (`.ws-claude-value-field`, the routine's prompt),
the code editor's own text, and the source textarea a rich text editor hides.

## How is a control that only a hover shows handled?

It is drawn at rest under `@media (hover: none)`: the Planning Board's "+"
(the day's first item leaves it the corner), a channel group's "⋯", a note
row's "⋯", Dropzone's "Remove". A new `opacity: 0` or `display: none` control
shown by `:hover` needs the same rule beside it. Marks that only point
something out (a chevron, a grip) do not.

## When does the Planning Board's bar take a second row?

Between 576 and 1000px of bar width (`@container ws-bar`), when its buttons do
not fit. The other bars keep one row there because their search gives way; the
Planning Board has no search. A phone keeps one row with "⋯".

## When does a Board card's last line wrap?

Only when the parts do not fit with the due date at its shortest: the date's
flex basis is 2.6rem and it grows up to its words (`max-width: max-content`).
A basis of `auto` would wrap cards whose date can still end in an ellipsis.

Tests: `tests/panel_touch_fields_and_board_test.php`.
