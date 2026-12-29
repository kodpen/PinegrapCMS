---
name: site-keeper-report-made
description: The Site keeper's words for an article or page it published (site_keeper_report_made.php) in the mail, the summary and on the card: its title, link, sources, Undo, one nobody could check
---

## What does the mail of a publication say?
- Before, an ordinary publication came under "The Site keeper saw something unusual", as "Form submission 756", with one link to the assistants' settings.
- Its subject is `Published: “<title>”`, or "New on the site: 2". Something unusual in the same mail goes first.
- Each article or page is a part: the time on the site's clock with its zone, "Sources", "Open the article on the site", "See this run or undo it in the panel" (without "undo" where a person applied it: that has no Undo) (`site_keeper.php?run=<job>`, after sign-in; nothing acts from the mail). What waits for a person leads to its run too.
- The same line stands in the summary under its duty and on the work card, for every reader of the channel; both read it anew, five by name, the others by their number.
- A free photo the run took stands in the part with its credit, as nobody has seen it (`site-keeper-photo.md`).

## When does the title stand there? (architect, 2026-12-28)
- The one exception to "none of the assistant's words": such a run read no customer's record, and the title is public already.
- Only for what the keeper published by itself and a visitor can open when the mail is built. Taken off meanwhile: kind and number. Approved by a person: "Published in “Blog”" or "A page was published".
- Read from the record's Title field (a page's title), never from the run's answer, and quoted under the site's own word.
- `ws_keeper_made_title_clean()`: one line, 120 characters, no markup, no quotation mark that closes ours, and nothing a mail program links by itself. An address beside the title goes alone; one inside it would tear it, so the sentence without a title stands. "Node.js 24 is out" stays.

## Where do the other words come from?
- A source is named as it stands in the permission's list, and only where the run read under it (`read_addresses` of the job). An address found elsewhere is not named.

## When is it sent?
- `ws_keeper_tell_now()` with a line `published` of a `form` or `page` under `did`: no line under `saw` and no yes of the run is needed.
- The run's own mail leaves out an article whose look is still owed (`ws_keeper_tell_changes()`), as it may be taken back; its look tells it. Where no look ever comes, the summary names it, by the moment it went live.
- Its look tells it at once (`article_live`, `_unseen`, `_back`, `_left` under `saw`, `site-keeper-publish-told.md`). Both halves share one claim for each article: the first tells it, the other is silent; that it was taken back or broke is told after either.
- A second article of the same day is told. A refused mail is kept on Communication > Sends and its claim stays, so it does not go twice.
- The heading is "The Site keeper published by itself", "published something new" where a person approved one, and "saw something unusual" only beside another line.

## What of one that could not be looked at?
- On a site that cannot open its own pages (a password before it, no key, a front that answers) the look ends as `unseen`. It is told as `article_unseen`, with the reason, by the rule of the others; as `article_live` the mail would claim a check nobody made.

Tests: `tests/site_keeper_report_made_test.php`, `tests/site_keeper_report_test.php`, `tests/site_keeper_summary_test.php`.
Related: docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-look-after.md, docs/memory/workspace/keeper-runs-screen.md
