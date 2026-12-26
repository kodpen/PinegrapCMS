---
name: paper-date-month-as-word
description: A paper whose language writes day and month in another order than the site shows the month as a word, "3 April 2026": pg_paper_date(), which papers ask it, what never does
module: paper_date
---

## When does a paper write the month as a word?
- When the paper's language and the site's date order (`DATE_FORMAT`) disagree on day and month: an English paper of a day-first shop, a German one of a month-first shop. 03/04/2026 is 3 April to one reader and 4 March to another. Before, nothing on the paper told which.
- Where they agree the paper keeps the date it had, byte for byte.
- The day stands first in either case, in the language's own form: "3 April 2026", "3. April 2026", "3 de abril de 2026", "3 avril 2026", "3 Nisan 2026".

## Who decides it?
- `pg_paper_date($value, $type, $language, $site)` (`includes/fn/paper_date.php`, loaded by its callers): the text, or '' when the caller goes on with its own format.
- The language's order: the format the site gave a language it serves (`site_languages.locale_date`), else the software's catalogue (`date_format`), else `pg_tr_known_languages()`.
- '' as well for a language that writes the year first (Japanese, Swedish: read one way only) and for one `lang()` has no month names in (Italian until its wording ships): it keeps its figures.

## Which papers ask it?
- Through `erp_document_date()`, only while a language is held for an outsider: invoice, return, quote, purchase order, delivery note, statement (reconciliation letter), with the e-mails and reminders beside them, and the day a line of a late fee or hours draft names. The panel and My Account's lists hold none and are as before.
- By themselves: the quote's page (`erp_quote_page_date()`), the signature on a quote, the buyer's order summary (`order_invoice_print.php`), the ship and delivery day of the printed order (`print_order.php`).
- Written with the month's name already (`get_absolute_time()`): the rest of the printed order, the packing slip, the pick list.
- An ERP receipt has no paper of its own; its day stands on the statement.
- A PDF kept at issue is served as it was made (erp-document-archive.md).

## What never asks it?
- What a machine reads: the e-documents' XML, the exports, the API, the webhooks. They state Y-m-d.

Tests: `tests/paper_date_test.php` pins the list of papers and the files that must not ask.

Related: docs/memory/core/date-language-pattern.md, docs/memory/erp/erp-document-language.md
