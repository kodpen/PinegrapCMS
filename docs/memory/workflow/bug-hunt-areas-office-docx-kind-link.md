---
name: bug-hunt-areas-office-docx-kind-link
description: Bug hunt of a Word paragraph's kind (heading, list) and links on its text (2026-12-06, PR #14061): what was fixed, what read clean, what was left
module: office_docx_kind, office_docx_link
---

## Which area and files?
- A paragraph's kind (Normal text, Heading 1-3, Bulleted list, Numbered list) and a link on a stretch of its text, saved through `pg_office_docx_save()` from the file window and a channel's preview: `includes/fn/office_docx_kind.php`, `includes/fn/office_docx_link.php`, `tests/office_docx_kind_test.php`, `tests/office_docx_link_test.php`. Hunted in PR #14061; `office_edit.php`, `office_docx_format.php` and `pg_office_view.js` were read, not changed.

## What was fixed?
- A link given a new address lost Word's Hyperlink character style (blue, underlined) and turned plain text: the style now comes off only on Remove link.
- A numbered list next to a heading that numbers itself joined the headings' numbering, so every heading after it moved one number on; with no other numbered list it reused that numbering. The headings' numbering is now never taken.
- A bullet made next to a numbered list with bulleted sub-items joined at the numbered level and came out numbered; a bulleted sub-item made numbered stayed bulleted. The level now follows the kind.
- A styles or numbering part written as one empty self-closed element refused every heading or list (`kind_unusual`).
- A bookmark's or permission's mark between two paragraphs hid the neighbouring list, so a new item started a new list.

## What read clean?
- The addresses taken (`pg_office_docx_link_value()`), the marks' address, a link cut in two, partial overlaps, two stretches to one address sharing a relationship, the relationship ids beside a kind's added part and a picture's; the kinds read, the heading style found by its built-in name or id, the added heading style and numbering in schema order, `pPr` order, refusals leaving the file unchanged.

## What was left?
- Issue #14063: a Turkish Word's link style id (`Kpr`) is not known, so Remove link leaves the blue underline; the fix needs the styles read where the save makes the link context (`office_edit.php`, held by #14047 then).
- A list style reached only through `basedOn`, and a style without `w:type` (paragraph by default) are not followed.
- Not opened in Word or LibreOffice.

Related: docs/memory/platform/office-docx-paragraph-kind.md, docs/memory/platform/office-docx-links.md, docs/memory/workflow/bug-hunt.md
