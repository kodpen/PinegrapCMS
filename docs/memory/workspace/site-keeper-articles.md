---
name: site-keeper-articles
description: What the Site keeper keeps to when it writes (site_keeper_articles.php): the Content rules as its voice, links in the article's language, no second article on a subject
---

## Whose voice does it write in?
- The site's Content rules, one text for every assistant (architect 2026-12-27): there is no second text and no second name; its label is "Content rules" everywhere, never "Voice and limits".
- `ws_keeper_voice()` is the one reader, for the runs, the second check and the screen. `ws_keeper_voice_shown()` gives the screen the first three lines and the link to the setting.
- Every run of a duty that writes for visitors or customers reads it, comment answers included, whatever the duty's words say (`ws_keeper_duty_writes()`). An empty text adds nothing and stops nothing.
- It gives no right, so a change of it asks no new permission. The keeper's next summary says that it changed and who changed it (`ws_content_rules_changed()`, a row of config_text written by the save).
- A site that writes its first Content rules gets their waits for private reads too (`content-rules-waits.md`).

## Where may a link of an article lead?
- To content any visitor finds (the site's content list, `site-content-reading.md`), to a product or group on sale, or to a file. "Include in site search" does not count (`site-content-unticked.md`). A page left out of the list, such as a login page, is refused as `unlisted`.
- One function judges it whatever form the address has: `ws_keeper_content_at($item, $query)`. `pg_link_parse()` leaves the query out of `item`, so it is handed over: a post of the default design is `/blog-post?r=<code>`. Symptom before (#22937): no such post could be linked to.
- Content in another language than the article's is refused as `language`. Turkish and English alone are told apart; a language that cannot be told is let through. A product has one address for every language.
- A link that already stands in the record is kept as it is.

## What stops a second article?
- `ws_keeper_twin_refused()` in the keeper's gate looks a new article (record or page) up in the site's list by title and text. The refusal gives the old one's address, not its title (it may be a visitor's), and asks to renew it.
- Renewing an article is a change of its record and is never held by this.
- What no visitor finds yet, the keeper's own drafts, proposals and pages: `site-keeper-twins.md`.

Tests: `tests/site_keeper_articles_test.php`.

Related: docs/memory/workspace/site-keeper-checks.md, docs/memory/workspace/workspace-content-rules.md
