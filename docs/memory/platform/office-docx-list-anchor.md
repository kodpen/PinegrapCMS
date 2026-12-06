---
name: office-docx-list-anchor
description: A table or picture put in after a Word list item is drawn after the whole list and saved after the list's last paragraph (listSpot() in pg_office_view.js), so the list stays whole
module: office_docx_table, office_docx_picture
---

## Where does a table or picture put in after a list item go?
- After the whole list, on the page and in the file alike: the document bar's Table and Picture, with the caret in any item (first, middle or last), put it after the list's last item.
- Its `data-after` is the list's last paragraph still shown: a deleted item at the end is passed over (never past the item the caret was in); an item added at the end on the page counts, by its own `data-after`, as the writer keeps added entries in reading order.
- The paragraph `insertTable()` adds when nothing follows the table is anchored there too.

## Which code does it?
- `listSpot(node, gone)` in `assets/js/pg_office_view.js` (`{place, after}`: the element drawn after, the paragraph saved after), used by `insertTable()` and `insertPicture()`; exported as `pgOfficeView.docTable.listSpot` and tested in Node by `tests/office_docx_table_bar_test.php`.
- A paragraph outside a list is its own spot, as before.

## What was wrong before?
- Until #13703 the page drew the table or picture after the list but sent `{after: <the item the caret was in>}`, so the writer (`pg_office_docx_paragraphs_add()`) put it right after that item: a table after B in the list A, B, C split the list, C standing below the table (issue #13698).

## What was checked?
- Sandbox, Chromium: File Manager → a .docx with a bulleted list A, B, C and a paragraph after it, caret in B, Table 2 × 2 at 1440 px and Picture (picker, a PNG): saved after C, read back with python-docx; reopened, drawn the same. A numbered list ending the document, Table at 390 px: table after C, the trailing empty paragraph after it. Not opened in Word.

Related: docs/memory/platform/office-docx-table-bar.md, docs/memory/platform/office-docx-picture-bar.md
