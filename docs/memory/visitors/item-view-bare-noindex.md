---
name: item-view-bare-noindex
description: A record or product page drawn with no item asked for (/blog-detay, /arac) carries noindex and answers 200; why noindex and not 404; where it is marked (#13081)
---

## What does a bare item view page answer?
- A page built in the designer whose record view (`form_item_view`) or product view (`catalog_item_view`) widget is drawn with no item asked for (no `?r=`, no `?pid=`, no address segment) gets `noindex` in its robots meta and still answers 200 (issue #13081).
- Before, it showed only the not-found text, answered 200, self-canonical and indexable; an unknown item already answered 404 (`pg_sw_item_missing()`).

## Where is it marked?
- The widget calls `pg_sw_item_view_bare(true)` (`includes/fn/widgets.php`); `get_page_content()` clears it before its widget pass and adds it to the robots decision as `$pg_item_view_bare`.
- The calendar event view widget marks it too when no `?id=` is asked for (#20674); an unknown event, one off the site or a removed date answers 404 (`commerce/event-page-head.md`).
- Never on the home page: sitemap.xml lists the home page whatever widget it carries (`sitemap-listed-pages.md`). An e-mail body and the SEO pass mark nothing.
- A noindex robots meta also keeps the page out of the hreflang alternates (`translation-head-alternates.md`) and keeps a `0` verdict for its language copies (`translation-index-verdict.md`).
- An item drawn on its own address (`/blog-detay/<item>`) keeps its own verdict per language and gets hreflang and sitemap alternates (`translation-item-verdict.md`).

## Why noindex and not 404?
- The page is real: menus, the designer's Preview and staff open it; a 404 would fill the 404 log and Search Console with an address nobody mistyped. sitemap.xml already leaves it out (`sitemap-listed-pages.md`).
- The legacy form item view page type still answers 404 with no reference code (`get_form_item_view.php`), as it did.
- A page converted from a classic page type keeps the classic rule: with no item in its address it answers 404 (`designer/legacy-converted-outside-flow.md`, #24356). Before, it answered 200 with noindex.

Tests: `tests/item_view_bare_test.php`.
