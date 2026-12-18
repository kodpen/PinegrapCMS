---
name: office-docx-format-hunt
description: Bug hunt of Word text formatting (office_docx_format.php, 2026-12-18): a colour with a line end let through, distributed and kashida paragraphs read as left; what read clean, what was left
module: office_docx_format
---

## What was fixed?
- A colour from a save (`set.color`) was checked with `/^[0-9A-Fa-f]{6}$/`; `$` lets one line end after the digits through, and `FF0000` plus a line end was written into `w:color`. The check, the reader's `c` and the drawn style now use the `D` modifier (`pg_office_docx_format_value()`, `pg_office_docx_run_look()`, `pg_office_docx_look_style()`).
- A paragraph whose `jc` is `distribute`, `thaiDistribute`, `lowKashida`, `mediumKashida` or `highKashida` (Word's distributed and Arabic justified kinds) was read and drawn as at the start, so Align left was already pressed and sent nothing: it could not be set left. They now read and draw as justify (`pg_office_docx_paragraph_align()`, `pg_office_docx_paragraph_props()` in office.php); Justify keeps their kind, Align left writes `left`.
- Tests: `tests/office_docx_format_hunt_test.php`.

## What read clean?
- Splits at a Turkish letter, an emoji (the editor turns UTF-16 units into code points before a save), and around a tab and a line break inside a run; spaces kept with `xml:space`.
- Runs joined back after bold is taken off, across three runs; runs in a link are formatted but stay in it.
- CT_RPr order of every written property, beside `w:lang` and a w14 property; theme colour and `w14:textFill` dropped with the colour.
- Highlight only by Word's names; size in half points, 8 to 72 pt, whole or half.
- Fields, tracked changes, comments and page breaks lock the paragraph (`pg_office_docx_paragraph_edit()`), so no format reaches them.

## What was left?
- Bold, italic and size are read from `w:b`, `w:i` and `w:sz` only: a right-to-left run given bold only by `w:bCs` (written by some tools, not Word) shows as not bold.
- Taking a format off writes it off only for `rStyle` or `pStyle`; a paragraph without a style takes Normal's look back, as documented in `office-docx-format.md`.
