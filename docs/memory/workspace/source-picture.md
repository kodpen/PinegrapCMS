---
name: source-picture
description: "A job takes a picture from a page it read: the tick at a listed source, the guards, the source line written by code, what Undo takes"
---

## Where is it allowed?
- Only where a person ticked, at that source of the duty's own list, that the site may use its pictures: `ws_source_picture_may()` (`assist_source_picture.php`) is the one place asked, and it asks `ws_keeper_news_pictures_may()` of the list (`site_keeper_news.php`). No list, no duty or no tick is no, so a person's flow takes none.
- Architect (2026-12-28): not a line of the Content rules; a taken picture is the site owner's risk. Asked by the host and port of the ticked address, whatever the path; another host, a paper's own picture host too, stays refused in this version, and the job's report says so once (`ws_source_pictures_elsewhere_said()`).
- The page the picture was read on stands under a ticked address (`ws_source_picture_page_may()`), path and all: on a platform many write on, one author's tick is not the others'.
- Or a ticked feed names it (`ws_source_picture_feed()`), asked by its address before a redirect. The feed is kept with the picture: it may drop the article before the press.
- Asked when the page is read, when the picture is taken, at each redirect and again when the change is applied (`ws_assist_picture_put()`).

## How does a job take one?
- `read_outside_source` with a web page answers with the page's pictures as `s1`, `s2` and their alternative texts, in a data block, only those that may be used, where the job may make pictures and propose a new record. A duty that reads apart (`site-keeper-news-read.md`) is told id and place alone, no alt.
- `propose_record` takes `files` {upload field: {"source": "page", "id": "s1", "alt": "…"}}, as it takes a free photo. The assistant never gives an address: the job's config keeps them (`source_pictures`), so a page's words cannot send a request anywhere.
- It is fetched as it is proposed and kept as a made thing (`m1`, with `from` and `source_url`), so whoever approves sees the file itself. It counts in "Made things a run"; six are asked of sources in a turn.
- One that fails leaves the post without a cover (`job-post-with-cover.md`).

## Which guards?
- `ws_assist_outside_walk()` is the one way to an outside address, for a page and a picture: usual ports, no local or private network, each redirect checked as the first address, the resolved address checked where it is called.
- At most 10 MB; type by its bytes (JPEG, PNG, GIF, WebP; SVG refused); at least 200 px on the short edge; at most `PG_SITE_PHOTOS_EDGE` on the long one. The pixels are drawn again, so the file's metadata is gone.
- File name: `picture-<host>-<sums>`, no word of the source.

## Who names the source?
- Code, as the change is applied (`ws_source_pictures_named()`): a paragraph `pg-picture-source` with the page's host and link, at the start of the longest formatted text, which stands under the cover. The first formatted field was tried and was an empty "media" field.
- A collection with no formatted text takes no such picture.
- A job's later change of the text or a translation keeps the line (`ws_assist_picture_sources_stay()`); a change that puts another cover in its place takes it out. A person may remove it.

## Where may it not go?
- Only on a new record: not on a page, a product, a record that stands, and not into a drawing of the job, where its source would be lost.

## What does Undo take?
- The record and the picture's public copy, when nothing else shows it (`job-post-with-cover.md`). The made file under the job's card stays.
- Only for what a job applied by itself.

## What was tried?
- On a sandbox with a local server as the source (confirmed 1, 2026-12-28): a ticked page, a feed's article (also dropped by the feed, or unticked, before the press), redirects, an SVG named as a PNG, an unknown id, a later edit, another cover, Undo. Tests: `tests/source_picture_test.php`.

Related: docs/memory/workspace/job-post-with-cover.md, docs/memory/workspace/workspace-flows-assist-picture.md
