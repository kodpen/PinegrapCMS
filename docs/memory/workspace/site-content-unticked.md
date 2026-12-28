---
name: site-content-unticked
description: Pages and posts whose "Include in site search" is off count as the site's content - links to them are allowed, a second article on their subject is refused; how they are read without the search index
module: site_content
---

## Does "Include in site search" (`page_search`) decide what an article may link to?
- No. A link is good when the page is published, a visitor may open it, it is not noindex and not for members only. The tick says only what the site's own search finds.
- Symptom before (until 2026-12-28): on a site with no page ticked (the sample site: all 180) the Site keeper refused every link to another page as `unlisted`, `read_site` kind `site_content` was empty, and a second article on a subject was not noticed.

## Where is the rule?
- `includes/fn/site_content.php`. An unticked page never enters `search_items`, so `pg_site_content_unticked()` reads it from `page` and `forms`, behind the same folders and noindex. The list, the nearest, the look for the same subject and `pg_site_content_at()` (what stands at one address) all take it in.
- Ask for one address with `pg_site_content_at($folders, $address)`, or with `true` for the end of a record's address alone (`/name`, `=CODE`); never by a query on `search_items`.

## Which pages and records are read?
- Pages of the types the index takes (`pg_render_pass_scope('index')`), without record pages, baskets and the like (`pg_search_index_skipped_widget_types()`).
- Records of the visual editor's lists: `pg_search_open_lists(false)`, the same reading without the tick.
- Records of a classic list by its own filters, handed to the designed lists' reading. A list that shows each viewer his own records is passed over, and one with a filter on a field named as a standard field. One that a filter closes (a field that is gone, an unknown operator) shows visitors nothing: the shared rule `pg_form_list_view_filters_closed()` is asked, as `tests/form_list_view_filter_closed_test.php` wants of every reader.

## What is told of such a record?
- Title, description, day and category only. What its record page shows is not known without drawing it, so the other fields (`fields` in the row, none for office use only) serve to compare subjects and to tell the language, and are never given out.
- For a subject search only title and description are read, without a score: they come after equal titles of the index.

- For the Site keeper's facts of other articles (`ws_keeper_articles_read()`) only title and description count as shown, so it reads less of such an article than of a ticked one.

## How does paging go on after the index?
- `next` is below 0 past the index: -1 minus the rows given. The API's cursor carries it as it is.

## Was it tried?
- Sandbox with the sample site (2026-12-28): nothing ticked, 79 pages and 66 records; then all ticked and the index run: the same 145 addresses, none more, none fewer. The whole reading took 154 ms the first time, a link's check 1 ms.

Tests: `tests/site_content_test.php`. Related: site-content-reading.md, site-content-look.md, site-keeper-articles.md
