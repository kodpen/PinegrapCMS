---
name: site-keeper-before
description: What the site looks at by code before an article of the Site keeper goes live (site_keeper_before.php): no script, form or embed, living links, no second article by now; what is judged as it writes
---

## What is looked at right before the publication?
- `ws_keeper_before_held()`, a line of `ws_keeper_held_more()`, so asked before the write and once more right at it. Only for a record the keeper made: what people wrote is theirs.
- `embed`: anything of `ws_keeper_embeds_in()`: a script, a form or its fields, an embedded page or player, a style, a handler on a tag, an address that is a script. An svg drawing and a button are free.
- It reads a text whole, tag by tag as a browser does, from every place a tag may begin, at a cost of its length. A text it could not read (`$read` false) is not clean: `embed` here, and refused as the run writes, whatever stood in the record before.
- An embed that stood in the changed text stays only as it stood: the whole tag, a script or style with what is in it.
- HTML shown in a text in escaped form (`&lt;script&gt;`) is free.
- `links`: a link of the site that leads to nothing a visitor finds, or to another language (`ws_keeper_article_links_wrong()`). It may have died since the article was written.
- `twin`: another article on the subject came meanwhile (`ws_content_look_home()`).
- What is held stays a proposal with the reason on its card; a person may still apply it.

## What is judged earlier, as the run writes?
- `ws_keeper_change_unread()` (`site-keeper-checks.md`): a figure or a text from the web has its address under "Sources", an outer link is one the run read, an embed is refused too, but one that stood in the changed text stays. A live page is made of a script and is not asked.
- An outer link is not asked again at the publication: a later run has not read it, and the text is the stored one.

## What is not looked at by code?
- Whether the text keeps the Content rules, and whether it is true: that is the second check's.
- Whether an address elsewhere still answers.

## By which function does a check of the keeper read a text by a pattern?
- `ws_keeper_reading($how, $pattern, $text, $read, …)` (`site_keeper_reading.php`): `match`, `all`, `replace` or `split`. Where the pattern gave up or the text is broken, `$read` is false and stays false, the answer is empty, and the check says "wait". Architect (2026-12-30): what a check could not read is never clean; every reading whose answer decides goes this way, one that only formats a text does not.
- The "after the web" right asks the same of links and files: a text whose links were not all read is outside it (`ws_keeper_after_web_links()`).
- `tests/site_keeper_reading_test.php` holds the list of the files brought over (`_site_keeper_reading_files()`): no pattern of their own in them, but the ones named there with their reason. A change that brings a file over adds it to the list.

Tests: `tests/site_keeper_before_test.php`, `tests/site_keeper_reading_test.php`.
Related: docs/memory/workspace/site-keeper-checks-unread-parts.md, docs/memory/workspace/site-keeper-own-draft.md, docs/memory/workspace/site-keeper-articles.md
