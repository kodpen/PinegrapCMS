---
name: office-docx-default-namespace
description: What a Word save puts into a main part written in the default namespace (no w: prefix): elements and attributes under w (or w2), pg_office_docx_main_prefix(), pg_office_attr_set() (#16826, PR #16865)
module: office
---

## What goes wrong in a part without the w: prefix?
- Some generators write `word/document.xml` as `<document xmlns="…/wordprocessingml/2006/main">`. An attribute takes a namespace only from a prefix, never from the default one, so `setAttributeNS($ns, 'val', …)` on an unprefixed element made libxml declare a made-up `default` prefix, lost when the element went into one built apart: `<tblW w="0" type="auto"/>`. Word then reads a table without widths or borders, or reports unreadable content (issue #16826, fixed by PR #16865).

## How is it written now?
- `pg_office_docx_main_prefix($node)` (`includes/fn/office.php`) gives the prefix to write with: the node's own, else `w:`, or `w2:`, `w3:`… when `w` is bound to another namespace there. A new element declares it itself: `<w:tbl xmlns:w="…">` inside an unprefixed body.
- `pg_office_attr_set($node, $local, $value)` changes an attribute in place, the one `pg_office_attr()` reads, so a width or a `colFirst` written unqualified stays one attribute; with none, it adds one in the namespace with that prefix.

## Who uses them?
- A paragraph's kind (`pg_office_docx_paragraph_kind()`, #16821) and every table writer: `pg_office_docx_table_element()` (new table, row, column, cell, `trPr`, `tblHeader`, the paragraph after a table), the width halved or given (`pg_office_docx_table_width()`), column bookmarks moved (`pg_office_docx_table_column_marks_move()`).
- A prefixed part writes as before, the part's own prefix, no second declaration.

## What is left?
- The same pattern in the format bar's writers (`office_docx_format.php`: `rPr` values, `jc`) and in a link's `anchor` and `history` (`office_docx_link.php`): not yet moved to the helper.

## What was checked?
- `tests/office_docx_table_namespace_test.php`: the issue's package, every attribute of the new table in the namespace, no `default` prefix, rows and columns put into an unprefixed table, a prefixed document as before, `w` bound elsewhere giving `w2`. Not opened in Word.

Related: docs/memory/platform/office-docx-tables.md, docs/memory/platform/office-docx-kind-hunt.md
