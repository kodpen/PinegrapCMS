---
name: turkish-letters-hunt
description: Bug hunt of names with ı, İ, ş, ğ, ü, ö, ç typed in the wrong case or without the marks, and put in order (2026-12-22): fixed, clean, left; which fold or order helper to use
---

## Why does a plain lower case lose a Turkish name?
- `mb_strtolower('KIRMIZI')` is `kirmizi`, not `kırmızı`; `mb_strtolower('İ')` and JavaScript's `'İ'.toLowerCase()` are i with a combining dot (U+0307), so "irem" is not in "İrem". `toLocaleLowerCase()` follows the reader's browser or the page, so an English "I" is lost on a Turkish page.
- `utf8mb4_unicode_ci` takes ş/s, ç/c, ğ/g, ü/u, ö/o and İ/i as equal, ı as a letter of its own between i and j. A PHP check behind such a query must fold the same way, or it drops rows the query found.

## Which helper is for what?
- A panel filter box in JavaScript: `window.pgFoldTR()`; inside the Workspace bundle `window.PGWsKit.foldText()`; `workspace_side.js` is a bundle of its own, drawn before the kit exists, so it uses `pgFoldTR()`. No own `toLowerCase()` on a name.
- A list's SQL search: `pg_list_search_where()`; Workspace columns: `ws_text_like_sql()`. A person's or company's name: `pg_name_search_column()` in both, `nameHolds()` in `workspace.js` (`data/name-search-without-marks.md`).
- A name order made in PHP: `pg_geo_label_compare()` (the current language's order); a catalog page's items: `pg_catalog_browse_sort()`.
- A typed text against a marketplace's list: `mp_match_text_pick()`: case first, then the i letters as one, only when a single text fits. The other marks are not dropped there: that would be a guess.
- A name filed as the database's GROUP BY files it: `pg_visitor_report_group_key()`.

## What was fixed?
- A product option or brand in capitals ("KIRMIZI", "IŞIK") did not meet the marketplace's "Kırmızı", "Işık": the value went out as free text or the article was refused.
- The people pickers of a task, the Chats search and the label picker of the Workspace missed "İrem" for "irem", "Şule" for "sule"; the label picker offered to make "iade" beside "İADE", which the server refuses.
- The assistant's search of table rows dropped the rows its query had found ("cam sise", "YILDIZ").
- The visitor report left out the visits of a group whose spelling differed only by such a letter, made two headings of it across summarized and raw days, and put Ç and Ş after Z.
- The catalog page and its search put Ç, İ, Ş after Z.
- Filter boxes: Translations (find a page, search the glossary), an API application's permissions and channels, the image editor's Data tables, the installer's templates, live chat, the assistants' use list.

## What read clean?
- `pg_picker*`, the site search and its translated ranking, the settings screens' own searches, contact groups, the dashboard cards, the map, `matching.php` (article titles are written in ASCII first), the referral e-mail fold, `pg_email_address_matches()` (strict on purpose).

## What was left?
- Tag cloud and form list browse menus in byte order (#18262); panel lists with `strcmp()` or `localeCompare()` without a language, initials of "irem" as I (#18263); the designer assistant's component search (#18264).
- The label picker still offers "sikayet" beside "Şikayet": `ws_label_names_same()` keeps the marks apart.
