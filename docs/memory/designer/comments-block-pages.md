---
name: comments-block-pages
description: The classic comments block above 200 comments (#21490): the newest 200 first, page links to the rest, which page a comment's link opens; up to 200 the page stays byte for byte; figures
module: comments, classic_catalog_pages
---

## What does the classic block draw of a thread of more than 200 comments?
- Page 1 holds the newest 200 (`PG_COMMENTS_BLOCK_PAGE`) in the block's own order (oldest first; a product's reviews newest first), page 2 the 200 before them. The heading keeps the count of all comments, and each comment its number in the whole thread (`#n` in edit mode, the row's shade).
- 200 or fewer by what this viewer reads: the statements and the HTML are what they were, whatever the address asks (`tests/comments_block_pages_test.php`).
- Symptom before: 20,000 comments were one page of 31 MB, 1.5 s on the server and 6 s in the browser.
- A page is 200 comments, not 200 threads: the block reads no `parent_id`, so a reply may stand on another page than its comment.
- No setting. A page that shows no item pages everything it reads by the same rule. The search index still reads the whole thread, as of the comments widget; an e-mail draws the newest 200 without links.

## How is a page read?
- `pg_comments_rows()` with the option `part` (`size`, `page`, `comment`) answers `part` (`pg_comments_part()`, null for a thread drawn whole) and `in_parts` (more comments than a page, whatever the view).
- The page's ids first (time, then id, newest first, `LIMIT`), then the rows of those ids: no page repeats or loses a comment of one second. The tie-break is there only above 200.
- A record that left other pages ([[comment-record-threads]]) is read whole over all of them, since copies of one comment are told apart in PHP; its page is then cut from the rows by the same rule.

## Which page opens?
- `?comments_page=N` wins, past the end the last; else the page that holds `?comment=<id>`; else the newest. A comment the visitor may not see opens the newest.
- Above 200 comments a named comment leaves the featured filter, as in the widget ([[comments-widget-pages]]). The e-mail links, the way back after a post and the panel's links name it already, a pending one too.
- The Share link names the comment (`software.comment_part_url()`, `frontend.src.js` and the hand-kept `frontend.min.js`). An older link with `#c-<id>` alone is sent on by the same script when that comment is not on the page.

## How do the links look and what do search engines get?
- Bootstrap pages: the widget's `pg_sw_pagination_html()`. Classic themes: the classic catalog's `pg_catalog_browse_links_html()`, classes `software_pagination`, page 1 without a number. Both end at `#software_comments` and keep `comments=all`; "Show All" and "Show Featured" drop the page and the named comment.
- As for the widget: no noindex, and the canonical address is the page's own, without the page number.

## Does the page cache keep the pages apart?
- It keeps no address with `comments_page` or `comment` at all ([[page-cache-record-address]]), so only the newest page can be kept; what makes it old did not change.

## What does it cost now?
- Sandbox, PHP 8.6, MariaDB 10.11 and MySQL 8.0, 2026-12-26: 5,000 comments 0.35 s to 0.04 s on both; 20,000 comments 1.46 s to 0.06 s and 1.50 s to 0.08 s; any later page the same. HTML 31 MB to 0.35 MB, browser 5.9 s to 0.3 s.
