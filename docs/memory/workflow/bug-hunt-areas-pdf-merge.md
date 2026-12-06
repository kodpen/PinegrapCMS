---
name: bug-hunt-areas-pdf-merge
description: Bug hunt of the PDF merger behind Print Labels (2026-12-06): three faults fixed (nested keys read as a dictionary's own, /Kids as a reference, tree nodes without /Type), what read clean, what was left
module: pdf_merge
---

## Which area was hunted?
- `includes/fn/pdf_merge.php` whole: the object scan, object streams, stream data and its length, the catalog and page tree walk, inherited values, renumbering, the written file. Earlier fixes in `commerce/pdf-merge.md` (#4610, #7745, #13398).
- Checked with hand-written files in `tests/pdf_merge_test.php` and with reportlab and pypdf files (object streams, an incremental update with a rotation) read back by strict pypdf and `pdfinfo`.

## What was fixed?
- A key was taken from anywhere in a dictionary: a catalog writing `/Names << /Pages … >>` before its `/Pages` lost every page, and a `/CropBox` inside a page's `/BoxColorInfo` kept the inherited crop box off. `pg_pdf_value()` now walks the dictionary's own key/value pairs (`pg_pdf_value_at()` reads one value).
- A `/Kids` array kept in an object of its own was read as one kid: the label was listed as one that could not be read. The reference is now followed.
- A page tree node without `/Type`, which viewers open, had no page found. A node with `/Kids` is now a tree node, one without a page, as pypdf and other readers take them.

## What read clean?
- Stream ends ("endobj" inside data), the later copy of an object (plain or packed), the object stream header, xref streams dropped, the last `/Root`, inherited values and their own-value check, the literal splice, renumbering, xref offsets. 300 documents merge in well under a second.

## What was left?
- An encrypted label (even one with an empty password) is still left out and named on the note page: no decryption is written.
- A `/FlateDecode` object stream with `/DecodeParms` or another filter in front, a stream keyword followed by a lone CR, a zlib stream with a wrong checksum and an "endobj" inside a literal string of a plain object are not read; none met in labels.
- Each document's old catalog and page tree nodes are written as unreferenced objects; viewers and pypdf follow the xref and the new tree.
- `/Parent` is removed from a page by a regex over the whole dictionary, so an inline annotation's own `/Parent` goes too; inline annotations are not met in labels.
