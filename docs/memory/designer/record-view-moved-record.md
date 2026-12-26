---
name: record-view-moved-record
description: The old address of an article moved to another section's page: a record page that no longer shows a record sends the visitor (302) to the live page that does; which pages count, for whom (#19424)
module: record_moved_address
---

## What does the old address of a moved record answer?
- It leads to another page that shows the record, only when the site already links the record there or the reader may open that page. None: 404 as before. Before, a link already sent in a newsletter answered 404 once the editor moved the article (#19923).
- `/<page>/<name>`, an old name (`platform/record-rename-address.md`) and `?r=` alike, GET and HEAD. 302 with `Cache-Control: private, no-store`: the record may move back. The visitor's query is kept, the language too.
- Asked in `get_page.php` before the folder of the page left, so an article that became free opens for everyone from its old subscribers' address; the target page asks its own sign-in.

## When is no page looked for?
- The page left is not a public record view, has a filter on the viewer or one that cannot be read, or shows the record in another view.
- A filter on today's date keeps the record out (`pg_record_moved_date_filters()`): planned or over is not moved.
- The record is not Complete, or its form is switched off.

## Which pages count (`pg_record_moved_pick()`)?
- Live standard pages of the form whose own first record view passes the record: not archived, binned, a draft or past `unpublish_at`.
- Public, guest and registration folders count for everyone.
- A private or membership folder counts while a list open to everyone, on a public page, links this very record there; else only for a visitor who may open it. A subscribers' section whose only list is private: a guest gets 404. "A product on sale opens the folder" is no reason: it would tell that an unlisted record exists.
- A record view without filters (an e-mail's page, a desk) shows hidden records too: it counts only while a public list links the record there.
- Staff who may edit the record: only pages that count for everyone; else they see it marked not live (`record-view-staff-preview.md`).
- Several: open before sign-up before closed, then a page a public list links to (the address of lists, feeds and the sitemap), then the lowest page id.

## What must a refusal not tell?
- Status, headers and body are those of a record that does not exist. The search for the form's record pages takes most of the time (12 ms with 295 pages), so an unknown name or code asks for it too (`pg_record_moved_pages()`); a record the page shows never does.

## How do short links agree?
- A one-time or counted link is spent only when the page that shows the record lets the visitor in (`platform/short-link-closed-destination.md`).

## What stays open?
- Comments, watchers and views follow the record: [[comment-record-threads]]. `/<list>/<name>` of a list whose detail page keeps the record out still answers as an unknown name.

Tests: `tests/record_moved_address_test.php`. Sandbox 2026-12-24: guest, reader, member, staff; page cache on; a second language.

Related: docs/memory/designer/record-view-filters.md, docs/memory/platform/record-rename-address.md
