---
name: erp-document-template-css
description: CSS of the ERP document templates that dompdf reads its own way: overflow-wrap anywhere for long words (#11434), never text-transform uppercase
---

## Why do the line cells carry `overflow-wrap: anywhere`?
- Line cells and the buyer block carry `overflow-wrap: anywhere` (invoice, delivery note and purchase order templates, #11434, #18421; the delivery note's `.notes` too): dompdf's table widens a column to its longest word, so a description without a space pushed the amount columns off the page; `break-word` does not change that width, `anywhere` does. A normal name wraps as before. Custom templates and kept PDFs are not changed.
- The line number's cell is `td.no` (`white-space: nowrap`): with `anywhere` its narrow column broke 100 into "10" and "0".

## What happens when the amounts are long?
- Amounts never wrap, so five columns of millions took the description's room (three letters a line) and ran past the margin (#20678). `erp_document_lines_size()` (`includes/erp/document.php`, pure) adds up the widest amount of each column: over 54 characters the lines table takes the class `small` (7pt), over 78 `smaller` (5.5pt), else none.
- The class is the placeholder `lines_size`, on the invoice (quote, return) and purchase order templates. A template a shop saved keeps its own table until it adds it.
- Tests: `tests/erp_document_long_lines_test.php`.

## Why is `text-transform: uppercase` never used?
- Never use `text-transform: uppercase` in template CSS: dompdf confuses dotless/dotted I (`i` → `I`). If capitals are needed, write the text in capitals.

Related: docs/memory/erp/erp-invoice-document-pdf.md, docs/memory/core/dompdf-embedding.md
