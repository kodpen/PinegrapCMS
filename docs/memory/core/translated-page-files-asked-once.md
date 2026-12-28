---
name: translated-page-files-asked-once
description: How a page in a second language learns which of its addresses are files (pg_tr_path_is_file()): asked together for the page, with the database's own comparison; queries before and after
module: translate
---

## Why does a translated page ask the files table?
- `pg_tr_rewrite_links()` gives each address of a page the language's prefix; a file keeps its one address. Whether an address is a file is told in this order: the software directory, `robots.txt` and `sitemap.xml`, a file on disk, a name in the files table. Before, the last was one query for each address of the page.

## How is it asked now?
- The links are gone through twice. The first pass keeps nothing: `pg_tr_files_read_ahead()` collects the paths that need the table, `pg_tr_files_among()` asks for 500 at a time, and the second pass finds the answers.
- The database compares, never PHP: `Logo.PNG`, `logo.png` and a name but for its accents are one name to the column's collation. The first query finds the names written alike; the second asks `MAX(name = '…')` for each of the others, over the rows any of them matches, which for a page of links to pages are none.
- An address with bytes that are no UTF-8 is asked by itself, so that it cannot spoil the others' answers.
- An address asked outside a page's links (the language switcher, the language redirect, a canonical address, the menu links fetched ahead) is one query as before, or none when the page has asked for it.

## What did it bring?
- Sandbox, 2026-12-25, signed out, German, before → after: classic catalog of 45 groups 456 → 403 queries, designed 270 → 216; 2,000 groups 12,210 → 10,205 and 4,181 → 2,175 (the rest is the group menu, #21035); search with 90 found 409 → 301; blog post 214 → 205; home page 131 → 124. CPU the same, with 2,000 groups about 50 ms less.
- The source language asks nothing here.

Tests: `tests/translated_page_files_test.php`.

Related: docs/memory/platform/language-address-prefix.md, docs/memory/core/content-translation-link-addresses.md
