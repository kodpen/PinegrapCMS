---
name: site-keeper-article-wake
description: The one wake the site sets for an article the Site keeper wrote and may publish by itself (site_keeper_article_wake.php), so that an article of a weekly duty is not a week late
---

## Why does an article get a wake?
- An article is stored as a draft after the run's last word, so only a later run publishes it (`site-keeper-posts.md`). An article of an "every Monday" duty went on the site a week late.
- Architect (2026-12-28): the code, never the model, sets one wake once an article waits only for its second check: once for an article, within the hour, inside the day's number and the quiet hours. Held by the check, it gets no further one.

## When is it set?
- By `ws_keeper_apply()` right after the draft is stored (`ws_keeper_article_wake_set()`), five minutes ahead (`WS_KEEPER_ARTICLE_WAKE`); a run still at work moves it on.
- Only where `ws_keeper_article_waits()` says so: the duty publishes by itself, no trial week, the draft is its own as its run left it, the gate says `apply`, and nobody asked for its publication yet.
- One published in the same run after reading the web, one that waits on a card, and one written after other words from outside get none.
- Once: the row's `matter` is `md5("article\n<duty>\n<id>")`, which no name the assistant gives can make, and any row with it counts, one a person removed too.
- With as many wakes waiting as the site allows (20), none is set and the duty's next run publishes the article.

## When is it taken?
- `ws_keeper_article_until()` asks all of the above anew. The day's number reached: it waits for the site's next day. Quiet hours: for their end, unless the duty may publish in them. A paused duty: it is looked at every hour.
- Right taken back, draft touched, published or gone: the row ends as `removed` and no run starts. It is not `dropped`, which the summary tells as overdue.

## What does the woken run do?
- `ws_keeper_wake_brief()` gives it its one article in place of news, notebook and posts, for an outside assistant too; `ws_keeper_article_refused()` in `ws_keeper_call_refused()` lets it write that publication alone. So it writes no second article and sets no wake.
- The duty's next ordinary run counts "since the last run" as before: a single wake never moves it (`ws_keeper_last_look()`).

## Tried?
- On a sandbox with stand-in answers (confirmed 1, 2026-12-28): the draft got its wake and the woken run published it; held by the check it got no second one; a post whose picture was gone was mended and stayed; the day's number reached moved the wake to the site's midnight. The general job's own start was not tried, as the sandbox has no subscription.

Tests: `tests/site_keeper_article_wake_test.php`.
Related: docs/memory/workspace/site-keeper-single-wakes.md, docs/memory/workspace/site-keeper-publish.md
