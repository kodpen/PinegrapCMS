---
name: site-keeper-user-docs
description: What the Site keeper's page on pinegrap.com has to say to a site that updates to 2026.11.0: the line WS_SITE_KEEPER_OPEN and what happens to a keeper that was set up earlier
---

## What must the user documentation and the release notes say about updating?
- This sentence, word for word; the panel itself shows no such text:

  If you turned the Site keeper off by removing its line, its duties start again; pause it on its page, or write `WS_SITE_KEEPER_OPEN` as false before you update.

## Why does a keeper start again?
- `WS_SITE_KEEPER_OPEN` was false in the code before 2026.11.0 and is true since. A site that tried the keeper named it true in `data/config.php`; one that took that line out meets the new value, and its keeper is still set up and allowed.
- A site that names it false stays shut: no duty starts by its rhythm, by a wake or by a person's press, and no tokens are used (`test_site_keeper_shut_by_its_line_starts_nothing()`).
- Nobody is mailed of it either: before #22921 such a site was told every day that its subscription is not valid. `ws_keeper_start_waits()` asks the line before anything else, and `ws_site_keeper_look()` sends no summary or other mail while it is false; the heartbeat goes on. Where the line is true, a subscription that ended is still told once a day.
- The line is asked when a duty starts: a run already under way goes to its own end.

Related: docs/memory/workspace/site-keeper-row.md
