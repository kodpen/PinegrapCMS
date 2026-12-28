---
name: site-keeper-after-web
description: The Site keeper's right "Publishes after reading the web" (site_keeper_after_web.php): one new article or page a run, what else waits, how the draft is published in the same run, the quiet hours
---

## What does the right let a run do?
- Architect (2026-12-28): a run that read the web may do one thing by itself: publish one new article or page in the collection or folder the permission names, with its pictures and languages. No other record, no mail, no change of an older text; links only to its sources and the site.
- `after_web` of a duty: quoted from its words, given whatever the site's "Jobs that cannot be undone" says (`site-keeper-gate.md`), dropped where the area is not narrowed (`place`). It is not `outside_texts`, which stays a person's.
- Architect (2026-12-28): giving it, or the plain right to publish, sets the duty's report to `at_once` (`ws_keeper_plan_over()`); a person may choose the summary afterwards.
- It can be given and used only where the duty reads its listed sources by the call without tools (`ws_keeper_after_web_apart()`, which asks `site_keeper_news_read.php`): the run sees facts with quotes, never a source's words. Without that file no duty can have it. `WS_KEEPER_AFTER_WEB_OPEN` is false besides, so nobody can give it yet.

## What does the guard ask?
- `ws_keeper_after_web_lists()`, a closed list, asked in `ws_content_rules_stamp()` and `ws_assist_pn_held_why()`, and before "words" is answered in `ws_keeper_apply_why()` (`ws_keeper_after_web_holds()`); `ws_keeper_after_web_publishes()` in `ws_assist_gate()`.
- One new thing a run (`ws_keeper_after_web_done()`, an undone one counts); its own words, files, share picture and languages; its publication. A link leads to the site or an address the run read (`read_addresses`), a mail link never; a file is the job's own or public already.
- With no report address left the right holds nothing (`ws_keeper_after_web_unheard()`): the article waits on its card with the reason. The permission itself cannot be given without one (`ws_keeper_allow_action()`).
- It passes the words from outside alone: the trial week, the day's count, the second check and the rest of the guard stand. A page counts once a day, by its `page_publish`, not by its `page_new` with `publish`.
- A record whose completion would write to anybody waits (`pg_submitted_form_completing_sends()`).

## Which words from outside does it stand?
- Those of listed sources read apart (`read_apart` of the job's config). A source read whole and everything else that marks a job (a comment, an order, an MCP tool, a picture looked at, a form's record, a note) also sets `outside_else` of the job's config, and then the right holds nothing. Web search holds it off too: free search is a second right, not there yet.

## How is an article live in the run that wrote it?
- A job's new record is always a draft. Once `ws_keeper_apply()` wrote it, `ws_keeper_after_web_follow()` stores its publication as a second change and applies it through the same guard. It takes over the second check's yes to the draft, whose text it publishes. A page's publication is stored by its writer and applied there too.
- A page's draft of an earlier run counts as the run's one thing when the journal says that this duty made it and the page is as the keeper left it (`wrote.rows`, `ws_keeper_page_rows()`): published, never changed.

## And in the quiet hours?
- `at_night` of a duty lets it publish in them, never write to a customer (`ws_keeper_held_why()`, where the held time is decided, and `ws_keeper_publish_why()` for the day's count). Else the draft is held and a tick writes and publishes it when they end (`site-keeper-second.md`).

## Which folder counts?
- A draft page counts by the folder Publish puts it in, never the drafts' own (`ws_keeper_after_web_inside()`), for the plain right to publish too.

Tests: `tests/site_keeper_after_web_test.php`, and on a sandbox.

Related: docs/memory/workspace/site-keeper-alone.md, docs/memory/workspace/job-outside-words-mark.md
