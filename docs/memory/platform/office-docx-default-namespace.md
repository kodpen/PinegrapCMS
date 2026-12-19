---
name: office-docx-default-namespace
description: Word save into a main part in the default namespace (no w: prefix): elements and attributes under w or w2 via pg_office_attr_set(); tables (PR #16865), format bar and links (#16892)
module: office
---

## What goes wrong in a part without the w: prefix?
- Some generators write `word/document.xml` as `<document xmlns="…/wordprocessingml/2006/main">`. An attribute takes a namespace only from a prefix, never from the default one, so `setAttributeNS($ns, 'val', …)` on an unprefixed element made libxml declare a made-up `default` prefix, lost when the element went into one built apart: `<tblW w="0" type="auto"/>`. Word then reads a table without widths or borders, or reports unreadable content (issue #16826, fixed by PR #16865).

## How is it written now?
- `pg_office_docx_main_prefix($node)` (`includes/fn/office.php`) gives the prefix to write with: the node's own, else `w:`, or `w2:`, `w3:`… when `w` is bound to another namespace there. A new element declares it itself: `<w:tbl xmlns:w="…">` inside an unprefixed body.
- `pg_office_attr_set($node, $local, $value)` changes an attribute in place, the one `pg_office_attr()` reads, so a width or a `colFirst` written unqualified stays one attribute; with none, it adds one in the namespace with that prefix.
- On an unprefixed element, PHP's DOM finds the default-namespace binding first and makes up `default:` whatever prefix is asked for. So `pg_office_attr_set()` first declares the prefix on the element (`xmlns:w`), and the element is then written under it too: `<w:jc xmlns:w="…" w:val="center"/>` inside an unprefixed `pPr`.
- An element is placed in the part before its attributes are set, so the prefix lookup sees the part's bindings (w taken elsewhere gives w2).

## Who uses them?
- A paragraph's kind (`pg_office_docx_paragraph_kind()`, #16821) and every table writer: `pg_office_docx_table_element()` (new table, row, column, cell, `trPr`, `tblHeader`, the paragraph after a table), the width halved or given (`pg_office_docx_table_width()`), column bookmarks moved (`pg_office_docx_table_column_marks_move()`).
- The format bar's writers (`office_docx_format.php`): every `rPr` `val` (bold, italic, underline, colour, highlight, size) and the paragraph's `jc`; a link's `anchor` and `history` (`office_docx_link.php`). Issue #16892: before, they wrote `default:val`, `default:anchor`, and the runs moved into a link came out as `default:r`.
- A prefixed part writes as before, the part's own prefix, no second declaration.

## What was checked?
- `tests/office_docx_table_namespace_test.php`: the issue's package, every attribute of the new table in the namespace, no `default` prefix, rows and columns put into an unprefixed table, a prefixed document as before, `w` bound elsewhere giving `w2`.
- `tests/office_docx_format_namespace_test.php`: bold, underline, colour, size and alignment, an anchor and a web link in an unprefixed part, every attribute in the namespace; a prefixed part as before; `w` bound elsewhere giving `w2`.
- Neither opened in Word.

Related: docs/memory/platform/office-docx-tables.md, docs/memory/platform/office-docx-kind-hunt.md
