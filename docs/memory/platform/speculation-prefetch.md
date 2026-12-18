---
name: speculation-prefetch
description: Speculation Rules prefetch of menu links (2026.11.0, 11.0.127, #3184): what the block lists, what is left out, who gets none, the Features switch, counting and the page cache
module: speculation
---

## What does a page get?
- `includes/fn/speculation.php`. One `<script type="speculationrules">` before `</head>`: a `prefetch` rule, `source: list`, `eagerness: moderate` (a 200 ms hover or a pointer press), at most 20 URLs (`PG_SPECULATION_MAX_URLS`). No document rule and no prerender (decision #3184). Only Chromium browsers act on it.
- Spliced by `pg_speculation_rules_inject()` in `get_page_content.php` after the smart active pass, outside edit mode and e-mail. That one place serves designer and classic pages; `includes/fn/output.php` and `includes/fn/designer.php` are not touched.

## Where do the addresses come from?
- Menus note what they draw with `pg_speculation_note()`: `get_menu_content()` (classic `<menu>`, after its access check) and the Menu widget (`_render_system_widget_menu_region()`, the rows of `pg_sw_list_menu_rows()`). Navbar links of designer pages are read from the finished HTML: `<a>` with class `nav-link` and no `data-bs-toggle` (`pg_speculation_nav_hrefs()`). Other links of the page are never listed.
- `pg_speculation_take()` hands the noted ones over and forgets them, once per page.
- A render that splices no block (e-mail, edit mode) drops what its own menus noted: `get_page_content()` takes `pg_speculation_mark()` first and calls `pg_speculation_forget_since()` instead of the splice. Before it a job drawing many e-mails held every menu link, and a later page listed an e-mail's links.

## What is left out?
- Query strings, other hosts, the software directory, non-public folders, acting page types and designer pages holding acting widgets: `speculation-prefetch-left-out.md`.

## Who gets no block?
- `pg_speculation_rules_wanted()`: switch off, a signed-in member or staff (`USER_LOGGED_IN`, unknown counts as signed in). A page already carrying `speculationrules` (operator code) gets no second one.

## What does a page in another language list?
- The same block with its language's addresses (#3296; before it such a page got none, because `pg_tr_finalize()` adds the prefix to links only on the way out and the list named the source addresses). While `pg_tr_active()`, `pg_speculation_path()` takes a link already carrying the page's prefix without it (`/en/about` -> `/about`, so the page is found by name and the exclusions run on the rest), and `pg_speculation_localize()` passes each picked path through `pg_tr_prefix_path()`, the prefix rule of links, switcher and alternates. Its body is `pg_tr_prefix_path_rule()` (`includes/translate/render.php`), with the prefixes, page names and file check handed in so the tests run it without a database.

## Where is the switch?
- `config.speculation_prefetch` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1 (`upgrade_2026_11_0_speculation_prefetch()`), `SPECULATION_PREFETCH` in `init.php` (0 while the column is missing). Settings › Features, the Speed row (`pgset-page-cache`), "Prefetch Menu Links", drawn and saved only once the column exists. Running sites get it on.

## How are prefetches counted and cached?
- Counted once as a page view and session, as any request (decision #3184, point 3): a followed prefetch is served from the browser's cache with no second request. The not-found log still skips prefetch requests (`not-found-log.md`).
- A prefetch is what `pg_request_is_prefetch()` says (404 log, experiments; [[page-experiments-prefetch]]).
- Experiment views and page goals: not on a prefetch, by a beacon once shown ([[page-experiments-prefetch]]). Signed-in pages never carry the block, so a cached anonymous page (`page-file-cache.md`) carries the same block for everyone.

Tests: `tests/speculation_rules_test.php`. The stock config row test (`tests/innodb_test.php`) counts the column.
