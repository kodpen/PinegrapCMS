---
name: office-docx-kind-hunt
description: Bug hunt of a Word paragraph's kind and of paragraphs added and deleted (office_docx_kind.php, office_docx_paragraphs.php, PR #16821): what was fixed, what read clean, what was left
module: office_docx_kind
---

## What was looked at?
- `includes/fn/office_docx_kind.php` and `includes/fn/office_docx_paragraphs.php` through `pg_office_docx_save()`, on .docx files built in `tests/office_docx_kind_hunt_test.php` and in scratch repros, unzipped and checked part by part.

## What was fixed?
- A relationship naming `word/numbering.xml` or `word/styles.xml` while the part was missing: the part was written and a second relationship of the same type added, which Word does not open. The one there is kept (`office-docx-paragraph-kind.md`).
- An added relationship's id was the highest `rId` read with double quotes plus one: a file writing `Id='rId1'` got a second `rId1`. Ids now come from the package's own reading.
- A main part in the default namespace (no `w:` prefix) got `ilvl` and `numId` with an unqualified `val`: Word reads the list without its numbering. What a kind puts in is now written with a prefix.

## What read clean?
- No styles, no numbering, or neither: each part written once, named once in the relationships and the content types, every `numId`, `abstractNumId` and `styleId` resolving; ids of added nums and abstract numberings unique.
- Headings by built-in name ("heading 1" under any id: `Balk1`, `berschrift1`, `Kop1`), else by id; an added `HeadingN` never takes a taken id, of any style type.
- Numbering from the style taken off with the style for Normal and a heading; two list items in a row share one list; a numbered list after a bulleted one starts its own; a list in a table cell is a list of its own; the headings' numbering never joined.
- CT_PPr order kept (`pStyle` first, `numPr` after `keepNext` and `widowControl`); a `ns0:` prefix written as the part has it.
- Kind values other than the six (`other`, '', an array) refused as `none`; a position out of range `missing`; the same paragraph twice takes the last entry.
- Add and delete: a delete in a content control or a text box `locked`; the last of a cell or the body, the only one between two tables, a section end, one end of a bookmark refused; an add after the body's or a cell's last paragraph lets it go in the same save; adds, kinds and deletes with shifting positions in one save; nothing written when a step is refused.

## What was left?
- The same unqualified attributes in a new table of a main part without a prefix: `pg_office_docx_table_element()` in `office_docx_table.php`, issue #16826.
- A heading or list style reached only through `basedOn` (a custom "My Heading" based on Heading 1) reads and draws as Normal text: the reader follows a style's own name and numbering only.
- A paragraph's own `outlineLvl` stays when it is made Normal text; Word still lists it in the navigation pane.
- Not opened in Word or LibreOffice.

Related: docs/memory/platform/office-docx-paragraph-kind.md, docs/memory/platform/office-docx-add-delete.md, docs/memory/workflow/bug-hunt.md
