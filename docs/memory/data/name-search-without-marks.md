---
name: name-search-without-marks
description: A name typed without its marks or in two letters (Ozturk, Oeztuerk) finds Öztürk and the other way round: pg_name_search_column(), whose rules, how false finds are kept out
module: name_search, name_search_rules
---

## Which spellings of a name does a search find?
- With its marks, without them, and in the two-letter form of its language: "Ozturk" and "Oeztuerk" find "Öztürk", "Öztürk" finds all three (#21220). Before, ø, ł, đ and every oe, ue, ae, aa, th form were missed everywhere, ı outside a Turkish panel, and the Workspace's people list missed even "Ozturk".
- The two-letter pairs are data by language in `includes/fn/name_search_rules.php` (German, Danish, Norwegian, Swedish, Finnish, Icelandic, French: œ is oe, "Leboeuf" finds "Lebœuf"). A mark that is only dropped (Turkish, Spanish, Polish, Czech) needs no line: the collation does it.
- Every rule runs on every site: a name follows its person, not the site's languages. A language without a line gets no two-letter form; another script stays as it is.
- 1,000,000 contacts, list and count together: as fast as before within about a third, MariaDB 10.11 and MySQL 8.0 (2026-12-26).
- Left out on purpose: "Ozturk" does not find a stored "Oeztuerk" (two spellings, neither marked). "Djordjević" for "Đorđević" is not known either.

## How do I make a column a name?
- `pg_name_search_column('contacts.last_name')` in the columns of `pg_list_search_where()`, `ws_text_like_sql()` or `ws_ref_search_like_sql()`; `pg_name_search_sql()` in a query built as text; `pg_name_search_matches()` for a list in PHP; `nameHolds()` in `workspace.js`, its twin with the same pairs (`tests/name_search_test.php` compares them).
- For people and companies only. Products, pages, titles and `ws_fold()` keep their own rule. A field matched by equality or by a prefix, and whatever decides that two records are one person (import, sign-in, e-mail match), never asks it: it finds, it does not merge.
- A search that answers a few rows puts `pg_name_search_first_sql()` first in its ORDER BY, so the typed spelling is not pushed out.

## Why does "Poet" find "Pöt" and never "Pot"?
- A word with a pair or an i is asked in two steps: a wide pattern (`%p%t%`, `y_ld_z`), then the rows that fit are read with ö written as oe and ı as i. The second step is exact and runs on few rows.

## Why utf8mb4_unicode_520_ci, and is it safe on an old site?
- In the query only, no column changed. It holds ø = o, ł = l, đ = d, ħ = h; it does not hold ı = i, ß = ss, æ = ae, þ = th, hence the second step. Over 1,203 letters it lost none of the pairs `utf8mb4_unicode_ci` holds (MariaDB 10.11, MySQL 8.0, 2026-12-26).
- It stands behind `CONVERT(… USING utf8mb4)`: tried on utf8mb3, latin1, ascii, `utf8mb4_bin` and number columns over utf8mb4, utf8mb3 and latin1 connections, no error on either server. `COLLATE` straight on such a column is an error.

Related: docs/memory/data/catalog-search-turkish-i.md, docs/memory/ui/list-search-phone-number.md, docs/memory/ui/user-picker-search.md
