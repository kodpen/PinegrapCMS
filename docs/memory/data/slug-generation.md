---
name: slug-generation
description: Which function builds address names and file names, the letters of other alphabets (Cyrillic, Greek, Armenian, Georgian), which name a record keeps, the lowercase-order rule, files.name
module: address_letters
---

## Where is a title converted to ASCII?
- A name built for a URL is brought down to ASCII: IIS hands PHP the path re-encoded in the ANSI code page, so a stored UTF-8 name is never matched (404).
- `pg_address_to_ascii()` (`includes/fn/address_letters.php`) for addresses and file names: the common table plus the other Latin letters with marks, Cyrillic, Greek, Armenian, Georgian and combining marks. A new letter goes there; no other accent table.
- `pg_transliterate_to_ascii()` (`includes/fn/content.php`) is the common table, Latin only, for comparing, sorting and searching (data table filters, search folding, marketplace matching, carriers, sales map, person names). Never widen it: "Ева" would equal "Eva".

## How is a script written?
- BGN/PCGN for Cyrillic, Armenian, Georgian; ISO 843 for Greek; marks dropped, one value a sign whatever the language (щ `shch`, х `kh`, also in Bulgarian and Serbian). ъ is dropped before е ё ю я (Russian), else `a` (Bulgarian).
- Architect (2026-12-24): Arabic, Hebrew, Chinese, Japanese, Korean, Thai and the Indic scripts keep the number address (`?r=`); a catalog item is `item[n]`. A table cannot write them truthfully, and a wrong name is worse than a number.

## Which record gets a new name?
- One without a name, at its own next save (`update_submitted_form_address_name()`); a save of its form does not name it. The number address goes on opening.
- A stored name the common table made of the same title ("Обзор iPhone" is `iphone`) stays (`pg_address_name_kept()`); a new title gives a new name. A catalog address changes only when typed; a product import run again keeps `item[3]` (`pg_catalog_address_name_kept()`).

## Which function for which name?
| What | Function | Format |
|---|---|---|
| Submitted form, record | `create_address_name()` | `bulut-bilisimin-avantajlari`, at most 245 |
| Product / product group | `prepare_catalog_item_address_name()` | case kept: `Cay_Bardagi`, at most 245 |
| File name | `pg_ascii_file_name()` | name kept, underscore; `[ ]` are KEPT (version suffix) |
| Page name, short link | none | as typed; `seo.php` reports `url_non_ascii` |
- `prepare_file_name($name, false)` gives the name an upload stored before the other alphabets were spelled; the product import finds old pictures by it.

## Transliterate first or lowercase first?
- Transliterate first, THEN `mb_strtolower()`. The reverse turns `İ` into `i` + a combining dot, which split the word (`İçin` -> `i-cin`).

## What is `files.name`?
- It IS the address: every reader resolves `FILE_DIRECTORY_PATH . '/' . name`. Code that changes it renames the file on disk first; if `rename()` fails, no `UPDATE`.

## How does the product screen preview the address?
- `previewAddress()` (`assets/js/product_builder.js`) runs the save's steps with the table PHP passes as `asciiTable`, in its order; a blank or unchanged box on Edit shows `storedAddress`.

## Open: names in the site's own letters
- The lasting answer for the scripts left out. Lead: IIS keeps the raw path in `UNENCODED_URL` when it re-encodes. Not tried: whether PHP gets it under FastCGI, with URL Rewrite, for a file on disk; how links, sitemap and page cache carry such a name.

Tests: `tests/address_letters_test.php`, `tests/product_address_preview_test.php`.
