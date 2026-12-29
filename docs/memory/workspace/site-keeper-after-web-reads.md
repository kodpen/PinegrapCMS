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
- `find_photos`: a number, the size and the licence (`site-keeper-photo.md`).

## Is the run told?
- `ws_keeper_after_web_said()`: the cover is drawn, or a photo taken by its number where nothing can be drawn; opening a text ends the right for the run, so the new article comes first.

## Whose titles are told?
- Those of published records that only staff or the keeper wrote, by the proof of `site-keeper-site-text.md`, and the keeper's own drafts by its journal (`ws_keeper_site_texts($ids, true)`).
- Being live proves nothing: a visitor's record of a public form is complete as it is sent. A record of any other hand comes in the listing as its number alone, so that one of them in a home does not close the right for every run.
- Architect (2026-12-28): words that are not told cannot steer, so a listing that tells such a record by its number, kind and day alone leaves the right open. Nothing typed into it stands in the listing, a name or an address as little as the title.

## What of the articles of another hand?
- Architect (2026-12-28): an article that cannot be proved the team's reaches the writer through the reader apart, title and text as facts with quotes (`site_keeper_articles_read.php`). So the keeper knows them also where an application or Pinegrap AI is set up.
- The 10 newest published ones of the search, a visitor's too, once a run, in one call without tools. Read are the home's title (its own mark, or a field named title or subject) and the longest of its text areas (a home's first one may hold its picture), each only where its public page shows it; never another answer of the form. A home that does not say its title gives none.
- Its facts do not close the right. Without an answer the run goes on with the numbers. The duty's estimate counts one call more (`WS_KEEPER_SOURCE_TOKENS`).

## What closes it?
- An article's text, a comment, a form entry, an order, a mail, a picture, a file, a search of all kinds, another form's posts, web search, an MCP server. They set `outside_else` of the job's config.
- A ticked service closes it for the whole duty, called or not (`site-keeper-services.md`).
- The list and the articles set `outside_words` with `outside_own`: no other right acts on those words, this one still does.

Tests: `tests/site_keeper_after_web_test.php` (the duty's own order of calls, and each closing read), `tests/site_keeper_site_text_test.php`.

Related: docs/memory/workspace/site-keeper-after-web.md, docs/memory/workspace/site-keeper-site-text.md, docs/memory/workspace/job-outside-words-mark.md
