---
name: accented-letters-hunt
description: Bug hunt of French and Spanish letters in what they pass through (2026-12-29, #23409): names of downloaded files, addresses, sorting, search, imports; what was mended, clean and left
---

## What was mended?
- Names of downloaded files: the accountant's package, a Data table and the products CSV lost the letter under the accent ("Société Forêt" → `Soci-t-For-t`). They go through `pg_address_to_ascii()`.
- A bank line "VIR LEFEVRE" did not find the account "Lefèvre" (`erp_bank_name_fold()`).
- The ERP account import did not know French and Spanish headings ("Raison sociale", "Teléfono"); a person or company cell in French neither.
- Workspace: commands, pickers, saved replies and flow boxes missed "Élise" for "elise"; people whose name starts with an accent stood after Z (`ws_palette_people_order()`).
- Content tab of a record: "É" sorted last and was not found (`pg_rec_content_fold()`).
- "oeuvrard" did not find "Œuvrard", nor "coeur" "Cœur coulant": titles and texts by `pg_list_search_spellings()` and `pgFoldTR()`, names by the `fr` line of `pg_name_search_rules()` and `NAME_PAIRS` in `workspace.js`.
- An application "Forêt" was @for-t (`ws_app_handle()`).

## Which function do I use?
- A name of a file or an address: `pg_address_to_ascii()` (spells Cyrillic and Greek too). Comparing, sorting, searching: `pg_transliterate_to_ascii()`; never a new table of letters.
- LIKE is letter by letter: œ is never "oe" in it, nor does `%o%` fit œ, under `utf8mb4_unicode_ci` and `utf8mb4_unicode_520_ci` (MariaDB, 2026-12-29).

## What was tried and is clean?
- A CSV in Windows-1252 with semicolons into contacts and products: letters, "1 234,50" and yes/no cells right; named "Windows-1254" in the result, which holds the same French and Spanish letters. A Data table's reader the same, by function.
- "Crème brûlée", "Creme brulee" and "Crème Brulée" as three products: addresses `Creme_brulee`, `[1]`, `[2]`.
- `prepare_file_name()`, page addresses, contacts' Excel export, initials ("ÉL"), the PDF of an invoice in capitals ("ÉLÉONORE GARÇON"). By reading: no name is cut in the middle of a letter, `pg_sms_parts()` counts letters.
- Contacts list and Workspace search: elise, munoz, creme, coeur. The site's search page: creme, coeur for products.

## What is left?
- The heading "Date de fin d'adhésion" is not known to the contact import; the result names it.
- "coeur" does not find "cœur" in the site's full-text index of pages (`pg_search_index_match()`).
- SMS stop words have no ARRET or BAJA (issue #23421). A field called "Prénom" is `pr_nom` in a template (issue #23422).
- Not tried: the sheet of barcodes, shipping labels, a file uploaded in a browser.

Related: docs/memory/core/text-file-code-pages.md, docs/memory/data/slug-generation.md, docs/memory/data/name-search-without-marks.md, docs/memory/core/turkish-letters-hunt.md
