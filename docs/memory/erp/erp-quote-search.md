---
name: erp-quote-search
description: What ERP > Quotes and the Workspace's # list find a sales quote by (note, lines, account's phone, e-mail, tax number), and how a line's text is read out of the stored JSON
---

## What is a sales quote found by?
- Its number, its note, the text of its lines, its amounts and dates as typed, the number of the invoice it became, and its account: name, tax number, e-mail, phone by its digits. Every word has to be found, each in any of these; `!word` leaves out.
- Before (issue #19216), by its number and the account's name only: a repair estimated months ago was not found by the serial number in its note or by the customer's phone number.

## Who asks it?
- `erp_quote_search_where()` (`includes/erp/quotes.php`): the list (`erp_quote_rows()`) and the Workspace's `#` list (`ws_ref_search()`), so both find the same quotes.
- The word loop and the account's condition are the invoice register's own, shared (`includes/erp/invoice_search.php`); a column added to the account's search is found from both.

## How is a line's text read?
- The lines are JSON in `erp_quotes.line_data`. A LIKE on it alone would find every quote by a key's name ("description", "unit_price") and miss `1/2"`, stored as `1\/2\"`. The LIKE only picks candidates; the descriptions are decoded in PHP and compared there (`erp_quote_search_line_ids()`).

Related: docs/memory/erp/erp-invoice-register-cap.md, docs/memory/erp/erp-quotes.md, docs/memory/workspace/workspace-hash-picker.md
