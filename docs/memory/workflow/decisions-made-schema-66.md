---
name: decisions-made-schema-66
description: Decisions list, schema part 66 (2026-12-10): table page_item_translations keeps whether a translated item address (a record's page) may be indexed
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-65.md`.

## Where is the index verdict of a translated item address kept? (owner, 2026-12-10, channel message 1412, issue #13081)
- In a new table, made in a 2026.11.0 migration step with `install_create_table()`: `page_item_translations` (the page, the language, the item's address below the page, whether it may be indexed; primary key the first three). He chose "Yeni küçük tablo".
- Asked by PR #14778: under the default "reviewed" translation policy a translated record address (`/en/blog-detay/<record>`) got no hreflang and no sitemap line, because `page_translations.indexable` is kept for a page and a language (`visitors/translation-index-verdict.md`) and an item below a page has no row.
- Not chosen: an `item` column added to `page_translations` and to its primary key (it changes the key of a table every page read uses); no schema, items offered only under the "all" policy.
- The key has to fit the servers Pinegrap runs on (`release/database-server-compatibility.md`): MySQL 5.7+ and MariaDB 10.2+, 3,072 bytes.
- Column types, and when a row is dropped, are the PR's own call; the key has to fit the servers above.
