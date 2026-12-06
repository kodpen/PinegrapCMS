---
name: bug-hunt-areas-docx-format
description: Bug hunt of Word text formatting (2026-12-06, office_docx_format.php): fixed, read clean, left
module: office_docx_format
---

## Which area and files?
- Bold, italic, underline, text colour, highlight, font size and paragraph alignment set on or taken off a stretch of a Word paragraph: `includes/fn/office_docx_format.php`, its tests and the save path through `pg_office_docx_save()` (read, not changed). Hunted in the PR #14021.

## What was fixed?
- A run with a Word 2010 property (`w14:ligatures`, `w14:shadow`, `w14:textOutline`, `w14:textFill`) got an added underline, colour or highlight after it, out of the run properties' order; `w14:shadow` was read as `w:shadow`. A property of another namespace now stands after all `w:` ones (`pg_office_docx_rpr_place()`, `tests/office_docx_text_effects_test.php`).
- A colour set on text with a Word 2010 text fill (Text Effects on Word's Home tab) showed in the editor but not in Word, which draws the fill over `w:color`. Setting or taking off a colour now removes `w14:textFill`, as Word's font colour does; the outline and other effects stay.

## What read clean?
- The request's checks (stretches, values, limits, refusals), the marks and their joining, run splits at text, tab and break boundaries, joins of reached runs with `xml:space` kept right, bold/italic/underline written on and off (plain and styled), colour themes left off, sizes in half points, alignment written and kept, a document in the default namespace, the lock checked before a format or alignment is written.

## What was left?
- Cosmetic only, not faults: runs not rejoined when the rPr is pretty-printed or ordered differently, an empty `w:rPr` left behind when bold is taken off a run whose rPr held only it.
- The reader reads `b`, `i`, `sz` and not the complex-script twins Word draws in right-to-left runs (`bCs`, `iCs`, `szCs`); a file with only the twin shows plain in the preview. Not changed: what the preview shows is the reader's decided "own properties" rule.

Related: docs/memory/platform/office-docx-format.md, docs/memory/platform/office-docx-format-look.md, docs/memory/workflow/bug-hunt.md
