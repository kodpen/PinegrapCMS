---
name: bug-hunt-areas-office-docx-paragraphs
description: Bug hunt of Word paragraphs added and deleted in the .docx itself (2026-12-10, office_docx_paragraphs.php): nothing fixed, what read clean, issue #14872 left
module: office_docx_paragraphs
---

## Which area and files?
- Word paragraphs added (Enter, a split) and deleted (Delete the paragraph, a join) in the file itself, sent by the file window and a channel's preview with a save's paragraphs: `includes/fn/office_docx_paragraphs.php` and `tests/office_docx_paragraphs_test.php`. The other `office_docx_*.php` files and `office_edit.php` were read, not changed.

## What was fixed?
- Nothing: no fault was found whose fix fits the area without a decision.

## What read clean?
- The delete refusals (section break, drawing that is not a plain picture, locked text, a cell's or the body's last paragraph, the only paragraph between two tables, a bookmark or permission range reaching another paragraph), each checked as the document stands after later deletes.
- The properties a new paragraph copies (sectPr, pageBreakBefore, pPrChange and tracked marks left out; the mark's look given to its text), several added after one paragraph in order, adds mixed with tables and pictures, a deleted paragraph not counted as a new table's closing one, paragraphs gone with a row or table passed over.
- A random run of 400 saves mixing adds, tables, pictures and deletes on a body with three tables: every saved file kept a paragraph at the end of each cell and the body, and no two tables side by side.

## What was left?
- Issue #14872: Enter at the end of a section's last paragraph puts the new line into the next section in Word (the section break stays on the earlier paragraph). The table width rule (#14047) uses the same model, so the fix needs a choice.
- Deleting a paragraph whose bookmark ends at body level right after it is refused (`delete_bookmark`), as is a join into a paragraph holding a bookmark's other end. That is safe, and a fix would be new behaviour.
- Not opened in Word or LibreOffice.

Related: docs/memory/platform/office-docx-add-delete.md, docs/memory/workflow/bug-hunt.md
