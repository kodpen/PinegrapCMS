---
name: site-search-term-turkish-i
description: How a site search term is lower-cased for the rollup on a Turkish page (I becomes ı, İ becomes i) and elsewhere; why the four letters are not folded to one key (#13804)
module: site_search_stats
---

## How is a term lower-cased?
- `pg_site_search_term($query, $language)`: on a page whose language is Turkish (`tr`, `tr-TR`, `tr_TR`) a capital `I` becomes `ı` and `İ` becomes `i`; on any other page, or with no language, `I` becomes `i` and `İ` becomes `i` as before. `ı` and `i` typed in lower case stay as they are.
- The page's language is `pg_site_search_language()`: the visitor's language on a page served in another language, else the site's source language (`pg_tr_mail_language()`).

## Who passes the language?
- `pg_site_search_count()` (the counted search), `pg_site_search_click_script_for()` (the signed term a result click reports) and `pg_search_tuning_apply()` (the query matched against synonyms and promoted lines, through the `$language` of `pg_search_expand()` and `pg_search_promoted_for()`) fold with the page's language, so `IŞIK` typed on a Turkish page is counted, signed and promoted as `ışık`.
- `pg_site_search_click()` folds the signed term without a language: it holds no capital letter, so it does not change.
- The settings boxes (synonyms, promoted results) and the promote button fold without a language; the promote line is made from a stored term, already in lower case.

## Why not one key for I, İ, ı and i?
- Architect (2026-12-06): the stored term stays a spelling a person typed, because the promote line is made from it. No fold of the four letters into one key, and days already stored are not rewritten (#13804).
- So `işik` rows counted before the fix stay beside `ışık` for those days.

## What did it fix?
- #13804: on a Turkish site `IŞIK` was stored as `işik`, a spelling nobody typed, and counted apart from `ışık`.
