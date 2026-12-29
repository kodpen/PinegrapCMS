---
name: site-content-reading
description: How an assistant knows what the site already says: read_site kind site_content and GET /site-content, what is listed and left out, where summary and key words come from, whose rights count
module: site_content
---

## How does an assistant know what the site already says?
- `read_site` kind `site_content`, the route `GET /site-content` (`pages.content`, scope `pages:read`), so Claude and an application get the same over the API and MCP. Code: `includes/fn/site_content.php`, `pg_site_content_list($about, $limit, $after)`.
- Each row: title, address, kind (page or record), language, date, summary, key words. Without a subject the newest in the index first, then what the site search leaves out; with `search` (a subject, or a text of up to 4,000 characters) the nearest first, at most 60.
- Every window that has `read_site` has it; a flow's assistant job reads it under the area `page_info`.

## Where do the summary and the key words come from?
- From what the site keeps already: the site search index (`search_items`: description, keywords, text), a page's meta keywords, a record's category field that is not for office use only. Without a description the opening of the text stands in. Nothing new is stored, no schema step.
- The language is told from the text's small words (Turkish, English); any other text is said to be in the site's own language.

## Why is the index not enough by itself?
- It holds pages of every folder, private and member ones too, and never asks about noindex: the visitors' search narrows by the reader's folders. So each row is held against the site as it is now (`pg_site_content_open()`).
- A record of a classic list carries the list page's id, not the page that opens it: the record page's folder and noindex are asked for as well. A classic list has a row in `form_list_view_pages` for each collection of its page, one of them often empty.
- Only `public` folders count; the visitors' search also lists `registration` and `guest` ones, which ask for an account.

## What is left out?
- Drafts, the bin, archived folders, noindex, member, registration, guest and private folders, records that are not complete or that no list shows, files, calendar events.
- Not a page whose "Include in site search" is off: `site-content-unticked.md`.
- A classic record changed since the index read it, until the next hourly run.

## What does it cost?
- 205 characters in `read_site`'s description (about 93 tokens), only in a step that has that tool. 20 rows are about 5,800 characters (2,650 tokens). 13 ms on 32 rows (2026-12-27, sandbox).

## Whose rights count?
- Nobody's: a manager's request is told what a signed-out visitor sees, as the text goes to an outside service and into an article everybody reads.

## Can a reading be narrowed?
- `pg_site_content_narrow($rows)`: what each batch of open rows goes through before it is counted, set for one reading and taken away after it (`site-keeper-site-text.md`).

## What can the Site keeper's step for links call?
- `pg_site_content_list($text, …)` gives the nearest open addresses for a text in hand; links go only to addresses of that list, in the article's language.

Tests: `tests/site_content_test.php` (each closed door, on SQLite). On a sandbox all 32 addresses listed opened signed out with 200 and no noindex.

Related: site-content-unticked.md, site-content-look.md, workspace-ai-read-site.md, assistant-windows-list.md, docs/memory/designer/site-search-query-and-freshness.md, docs/memory/designer/site-search-index-text.md
