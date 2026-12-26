---
name: erp-on-behalf-paper
description: The printed invoice and quote (PDF, e-mail) group lines marked "Paid on the customer's behalf" (on_behalf) last with a subtotal; template tokens, page breaks, custom templates
---

## How does the paper show a marked line?
- The invoice, return, proforma, purchase and quote put the lines marked `on_behalf` after the others, under the label "Paid on the customer's behalf", and close them with a row "Paid on the customer's behalf – Subtotal" (base, tax, total). PR #21500, issue #20583.
- The lines keep their stored numbers, so a paper may read 2, 4, 1, 3.
- The totals box is unchanged; the group's amounts are already inside it. The group's total holds its tax (a purchase line keeps the supplier's tax, a sales line has none).
- The label is in the document's language, not the reader's.

## Where is it built?
- `erp_on_behalf_paper()` in `includes/erp/on_behalf_paper.php`, called by `erp_invoice_document_data()` only when a row is marked; the quote goes through the same function. Sums come from `erp_on_behalf_sums()`.
- E-documents read the stored rows, not this list: their payload is the same as before.

## Which tokens does a template have?
- On a line: `is_on_behalf`, `on_behalf_first`, `on_behalf_last`, `keep_next`. On the document: `on_behalf.count`, `.base`, `.tax`, `.total`, and `label.on_behalf`. ERP Settings lists them in the template's "Placeholder Reference".
- They sit on `lines` itself, never in a second list: a site's own template that knows only `lines` prints every line, without the label and the subtotal.

## Why is the note on these tokens in a block of its own in the built-in template?
- A template's HTML comment is printed into every document. Inside `{{#on_behalf}} … {{/on_behalf}}` it prints only with a group, so a document without a marked line stays byte for byte what it was.

## How is the group kept from being torn by a page?
- dompdf honours `page-break-after: avoid` on a table row, not page rules on a `tbody`. The label row and each line with `keep_next` carry it.
- A group of up to 8 lines (`ERP_ON_BEHALF_TOGETHER`) stays in one piece; a longer one may break between its lines, but its last line stays with the subtotal.

## What do the e-mails say?
- The invoice's and the quote's e-mail have a row "Paid on the customer's behalf" with the group's total right above "Total", only when there is a marked line. The invoice's e-mail reads it with one query (`erp_on_behalf_invoice_total()`).

## What does it cost?
- 200 lines, 40 marked: 6 queries before and after, HTML in about 9 ms, PDF about 0.9 s, 1 KB more HTML.

Test: `tests/erp_on_behalf_paper_test.php`.
