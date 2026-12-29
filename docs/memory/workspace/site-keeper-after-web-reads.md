---
name: site-keeper-after-web-reads
description: Which reads leave the Site keeper's right "Publishes after reading the web" open in a run and which close it (site_keeper_after_web.php): who wrote the words decides, not the tool that brought them
---

## What is the rule?
- Architect (2026-12-28): the writer that holds the right sees no words a stranger wrote, except as the reader apart gives them. Who wrote the words counts, not which tool brought them; an order of calls is no guard.
- Each read that leaves the right open is named (`ws_keeper_after_web_named()` and the function it names for each tool). Anything not named closes it, a new tool too.

## Which reads leave it open?
- A listed source read by the call without tools, and the list of the sources (`ws_keeper_after_web_reads()`). One that names an MCP server's tools closes it.
- `find_post_homes`, without the titles beside a subject (`about`).
- `search_records` of type form and `read_posts` of a home the permission names: the site answers itself with title, address and day (`ws_keeper_after_web_articles()`), as marked data.
- `read_site` `site_content`, narrowed to titles and addresses (`ws_keeper_site_titles()`).
- `find_photos`: a number, the size and the licence (`site-keeper-photo.md`).

## What if the run opens an article written from the web?
- Architect (2026-12-29): the right is not lost by accident. The answer is the reader's facts of it and the line that its text ends the right; the text comes only with `give_up_publishing` true. Reason: with one live article of its own a duty never published again, and a new article needs to know what was written, not its text. Who wrote the words still decides.
- The brief says so (`ws_keeper_after_web_said()`). `ws_keeper_after_web_article()` stands before `read_record` (its translations too), `read_page`, `read_page_as_visitor` (by the record's address), `read_module` (an entry, its versions). `read_posts` with the argument gives the posts whole. As an `error`, so it is not counted as opened.
- For a record the keeper made or one of the named collections, unless proved the team's or an own untouched draft; for a page the keeper made from the web, by its number.
- Facts are kept a run (`articles_facts`), no second call. An older one: title, address and that line.

## Whose titles are told?
- Those of published records that only staff or the keeper wrote, by the proof of `site-keeper-site-text.md`, and the keeper's own drafts by its journal (`ws_keeper_site_texts($ids, true)`).
- Being live proves nothing: a visitor's record of a public form is complete as it is sent. A record of any other hand comes in the listing as its number alone.
- Architect (2026-12-28): words that are not told cannot steer. Nothing typed into it stands in the listing, not its name or address either.

## What of the articles of another hand?
- Architect (2026-12-28): an article that cannot be proved the team's reaches the writer through the reader apart, title and text as facts with quotes (`site_keeper_articles_read.php`).
- The 10 newest published ones, the keeper's own from the web and a visitor's too, once a run, in one call without tools. Read are the home's title (its own mark, or a field named title or subject) and the longest of its text areas, each only where its public page shows it; never another answer of the form.
- Its facts do not close the right. Without an answer the run goes on with the numbers.

## What closes it?
- An article's text (the team's too), a comment, a form entry, an order, a mail, a picture, a file, a search of all kinds, another form's posts, web search, an MCP server. They set `outside_else` of the job's config.
- The list and the articles set `outside_words` with `outside_own`: only this right still acts.

Tests: `tests/site_keeper_after_web_test.php` (each closing read), `tests/site_keeper_article_facts_test.php`, `tests/site_keeper_site_text_test.php`.

Related: docs/memory/workspace/site-keeper-after-web.md, docs/memory/workspace/site-keeper-site-text.md, docs/memory/workspace/job-outside-words-mark.md
