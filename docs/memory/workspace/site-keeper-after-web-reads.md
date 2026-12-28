---
name: site-keeper-after-web-reads
description: Which reads leave the Site keeper's right "Publishes after reading the web" open in a run and which close it (site_keeper_after_web.php): who wrote the words decides, not the tool that brought them
---

## What is the rule?
- Architect (2026-12-28): the writer that holds the right sees no words a stranger wrote, except as the reader apart gives them. What counts is who wrote the words, not which tool brought them. An order of calls is no guard.
- Each read that leaves the right open is named (`ws_keeper_after_web_named()` and the function it names for each tool). Anything not named closes it, a new tool too.

## Which reads leave it open?
- A listed source read by the call without tools, and the list of the sources (`ws_keeper_after_web_reads()`). A list that names an MCP server's tools closes it: their descriptions are written outside.
- `find_post_homes`, without the titles beside a subject (`about`): homes, fields and choices are the site's own.
- `search_records` of type form and `read_posts` of a home the permission names: the site answers itself with title, address and day (`ws_keeper_after_web_articles()`), as marked data, a title cut at 100 characters.
- `read_site` `site_content`, narrowed to titles and addresses (`ws_keeper_site_titles()`).

## Is the run told?
- `ws_keeper_after_web_said()`: the cover is drawn, and looking for photos (`find_photos`, a stranger's captions) or opening a text ends the right for the run, so the new article comes first.

## Whose titles are told?
- Those of published records that only staff or the keeper wrote, by the proof of `site-keeper-site-text.md`, and the keeper's own drafts by its journal (`ws_keeper_site_texts($ids, true)`).
- Being live proves nothing: a visitor's record of a public form is complete as it is sent. A record of any other hand comes as its number alone, so that one of them in a home does not close the right for every run.

## What closes it?
- An article's text, a comment, a form entry, an order, a mail, a picture, a file, a search of all kinds, another form's posts, web search, an MCP server. They set `outside_else` of the job's config.
- The list and the articles set `outside_words` with `outside_own`: no other right acts on those words, this one still does.

Tests: `tests/site_keeper_after_web_test.php` (the duty's own order of calls, and each closing read), `tests/site_keeper_site_text_test.php`.

Related: docs/memory/workspace/site-keeper-after-web.md, docs/memory/workspace/site-keeper-site-text.md, docs/memory/workspace/job-outside-words-mark.md
