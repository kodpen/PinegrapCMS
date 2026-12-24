---
name: central-eastern-europe-shop-hunt
description: Bug hunt (2026-12-24, #20083) of a small shop in Poland, Czechia, Romania, Greece and Ukraine: A-Z order in the site's alphabet, filter boxes without marks, letters a search keeps apart, what waits
module: geo
---

## What was walked?
- Five sandbox sites with the Store template, each installed for its country (English panel, the site's language set in Languages and Translation): tax and shipping, twenty products by file, guest orders at 1440 and 390 px, a member, a return, an invoice, its PDF and e-mail, the receipt, search, lists. MariaDB 10.11; search and sorting also on MySQL 8.0.

## In which order do names stand?
- The catalogue's "Name: A → Z" sorts with `pg_language_collation()` of the site's own language: in Czech č after c and ch after h.

## What do the panel's filter boxes read?
- `pgFoldTR()` drops the marks of every alphabet, so "reznik" finds "Řezník" and "αννα" finds "Άννα"; before, the Turkish ones alone.

## Which letters does a search keep apart?
- Seen on MariaDB 10.11 and MySQL 8.0 (`utf8mb4_unicode_ci`): ł and l ("zolty" misses "Żółty", also in the page search), the apostrophes ' ’ ʼ ("м'ята" misses "М’ята"), ї and і, є and е, й and и.
- Alike already: ș/ş/s, ț/ţ/t, σ/ς, ґ/г, letters with an accent and without.
- In a script `toLowerCase()` ends a word in capitals with ς: "ΠΑΠΑΣ" typed misses "Παπασταθοπούλου". These wait for one shared table; ł and the apostrophes are not mended here.

## What read clean?
- Names, addresses and tax numbers through checkout, order, receipt, contact and ERP account; every letter in the PDF (DejaVu); encoded senders and subjects; address names of the files' products; ț and ţ, σ and ς in searches; sums and tax.
- A price typed "14,99" in an English panel's money box is read right once the box is left.

## What is proposed, not decided?
- Figures and dates of a site whose language differs from the panel's follow the panel: a Greek page writes "€1,234.56" and "12/24/2026".
- The currency's sign after the amount ("49,90 zł"); plural forms with three cases; invoice numbers by month; region files of the five countries; tax of products imported without a `taxable` column (0 today).

## What was left?
- An address name writes an apostrophe as a break ("M_yata"): changing it would move addresses already in use.
- A long word in the invoice's narrow Description column breaks inside ("Χειροποίητο|ς", `erp/erp-document-template-css.md`).
- A CSV saved in Windows-1250, -1251 or -1253 lost its letters: `core/text-file-code-pages.md`'s PR (#20131).
- The Workspace's own fold (`foldText()`) and the search of a translated page (`includes/translate/search.php`) do not know ł.

## What was not tried?
- A real spreadsheet program, the counter sale, a real mail server, the API, the site search page itself (its MATCH ran on both databases).

Tests: `tests/language_alphabet_test.php`.

Related: docs/memory/core/turkish-letters-hunt.md, docs/memory/core/names-in-alphabet-order.md, docs/memory/data/catalog-search-turkish-i.md
