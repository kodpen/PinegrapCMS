---
name: erp-quote-search
description: What ERP > Quotes and the Workspace's # list find a sales quote by (note, lines, account's phone, e-mail, tax number), and how a line's text is read out of the stored JSON
---

## What is a sales quote found by?
- Its number, its note, the text of its lines, its amounts and dates as typed, the number of the invoice it became, and its account: name, tax number, e-mail, phone by its digits. Every word has to be found, each in any of these; `!word` leaves out.
- Before (issue #19216), by its number and the account's name only: a repair estimated months ago was not found by the serial number in its note or by the customer's phone number.

## Who asks it?
- `erp_quote_search_sql()` (`includes/erp/quotes.php`): the list (`erp_quote_rows()`) and the Workspace's `#` list (`ws_ref_search()`), so both find the same quotes.
- The word loop and the account's condition are the invoice register's own, shared (`erp_document_search_where()`, `erp_document_search_account_where()`, `includes/erp/invoice_search.php`); a column added to the account's search is found from both.

## How is a line's text read?
- The lines are JSON in `erp_quotes.line_data`. A LIKE on it alone would find every quote by a key's name ("description", "unit_price") and miss `1/2"`, stored as `1\/2\"`. The LIKE only picks candidates; the descriptions are decoded in PHP and compared there (`erp_quote_search_line_ids()`).
- A row that writes letters as `\u0131` codes is always a candidate; the decoded text decides.
- The status is not searched: the list has a filter for it. The `#` list folds I, İ, ı and i whatever the panel's language; the list does on a Turkish panel, as every list does.

## How long does it take?
- About 0.3 s a word with 20,000 quotes of five lines (17.5 MB of `line_data`), 0.4 s for a word that every row's JSON holds; 0.03 s before, when the lines were not read.

Tests: `tests/erp_quote_search_test.php`.

Related: docs/memory/erp/erp-invoice-register-cap.md, docs/memory/ui/list-search-phone-number.md, docs/memory/erp/erp-quotes.md, docs/memory/workspace/workspace-hash-picker.md
