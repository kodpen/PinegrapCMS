---
name: sitemap-noindex-hunt
description: Bug hunt of sitemap.xml and the noindex rules (2026-12-17): the 50 MB file limit a translated sitemap broke, and what read clean (queries, folders, bin, drafts, escaping, lastmod, robots.txt)
module: seo
---

## What did the hunt fix?
- A translated sitemap.xml had no byte limit. `pg_tr_sitemap_render()` (`includes/translate/seo.php`) adds to every entry its hreflang alternates (source, each language, x-default) and an entry per language copy, and capped only the count (`PG_TR_SITEMAP_LIMIT`, 50,000).
- Symptom: with five or more target languages and some ten thousand addresses the file passed 50 MB, and a search engine refuses such a file as a whole.
- Fix: `pg_tr_sitemap_entry()` (pure) builds one entry within both limits, `PG_SITEMAP_BYTE_LIMIT` (52,428,800 bytes, `includes/fn/seo.php`). The file's size is counted as it grows, the `xmlns:xhtml` attribute included; a language copy that does not fit is left out, and an entry whose alternates do not fit keeps its plain form. Pages come first in the file, so the items behind them give way.
- Test: `tests/sitemap_byte_limit_test.php`.

## What read clean?
- Every query of `get_sitemap_info.php` that reads `sitemap` also reads `noindex` (pages, catalog detail, form item view, calendar event view; designed detail pages through the `noindex = 0` list).
- Private, member-only and archived folders, the Recycle Bin and the Drafts folder: `get_access_control_type()` answers private for the bin chain and the Drafts folder is created private, so their pages are never listed. (confirmed 1, 2026-12-25)
- Binned products and groups (`enabled = 0`), disabled groups, unpublished calendar events, incomplete records: left out.
- A failed query never yields an empty sitemap: `output_error()` and `pg_db_run()` stop the request, so no empty copy is kept.
- Addresses: page names, product and record address names go through `encode_url_path()` and `h()`; record address names are ASCII slugs (`create_address_name()`). `lastmod` is `gmdate('Y-m-d\TH:i:s\Z')`, UTC.
- The 50,000 count: `pg_sitemap_cap_urls()` keeps room for the additional content, and the language copies stop at the limit, not past it.
- Head and sitemap agree: noindex page, bare item view, missing item and the record staff preview are noindex in the head and absent from the sitemap; the home page is listed whatever widget it carries and is never marked bare.
- robots.txt names no page (`robots-txt-disallow-rules.md`).

## What was left?
- A foreign-host address in Additional Sitemap Content, under the "all" language policy, gets language copies on that host when its path matches a page name of this site (`pg_tr_alternate_url()` checks no host). Rare; not changed.

Related: docs/memory/visitors/sitemap-listed-pages.md, docs/memory/visitors/page-noindex-switch.md, docs/memory/visitors/translation-index-verdict.md
