---
name: feedback-chips-and-row-switch
description: Where pgFieldInvalid() puts the sentence of a chips field (under its box, marked on the ghost input) and of a switch at the end of a list row (data-pg-feedback-in)
---

## Where does a chips field's sentence go?
- Under its box. A chips field's hidden store stands before its `.chip-input.pg-chips` box (`pg_fields.js`, `el.pgChipsBox`), so `pgPutFeedback()` placed the sentence between them: above the box, and it broke `.tagin.is-invalid + .pg-chips`, so the box lost its red edge too (#16453).
- `pgPutFeedback()` and `pgFieldFeedback()` (`backend.src.js`) take `el.pgChipsBox` as the field's wrapper: the sentence goes right after the box, the store stays next to the box and the red edge comes from `.tagin.is-invalid + .pg-chips`.

## Who hears a marked chips field?
- People type in the box's ghost input (`.form-ghost`), not in the hidden store. `pgFieldAria()` mirrors the mark there: `aria-invalid="true"` and the sentence's id in its `aria-describedby` beside the help, both taken back when the mark goes.

## Where does the sentence of a switch at the end of a list row go?
- A `.pg-switch` at the end of a `.pg-card-inner-row` has no `.switch` wrapper nor `.form-field`; put after the input, the sentence became a flex item of the row.
- The switch names its place: `data-pg-feedback-in="<id>"`, the row's text column; the sentence is appended there and read from its last child. First user: Send e-mail without approval (`app_mail_send_view.php`, `d_mail_text`).

## How is it tested?
- `tests/bs6_inline_feedback_test.php` (Node, fake document): the chips sentence after the box with the ghost marked and linked, cleared with the help link kept; the row switch's sentence in the named element.

Related: docs/memory/ui/inline-feedback-placement.md, docs/memory/ui/pg-field-wrappers.md
