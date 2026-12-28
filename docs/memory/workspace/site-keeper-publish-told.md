---
name: site-keeper-publish-told
description: A publication of the Site keeper's once it stands: who is told of it and when, and what taking it back does (the post goes off the site, the duty pauses until "Go on")
---

## When is a publication told?
- After it was looked at as a visitor (`ws_keeper_look_tell()`): `ws_keeper_publication_told()` mails that it stands, was taken back or is broken and stays. After words from outside always, whatever the duty's report says; else where the duty tells at once.
- Architect (2026-12-28): the mail for an article written from the web goes out at once, whatever the person chose for the summary, and the one press that takes it back also pauses the duty.
- A mail the server refuses is kept on Communication > Sends: nobody tells of a publication twice.

## And a page it changed by itself?
- Told by the code when the run has come to rest, never by the run's `tell`: `site-keeper-pages-changed.md`. `ws_keeper_own_told()` decides for both whether the mail goes at once or with the summary.

## What does taking one back do?
- A person's press is the Undo on the change's card. Completing a record has none otherwise, as it writes to people; `ws_agent_undo_reverse()` gives one for a post the keeper published by itself (`ws_keeper_publication_own()`).
- A publication may carry the Status and the date the site filled for its page: `answers` with their names in `filled`. The Undo stands only where the answers differ in exactly these (`ws_keeper_publication_alone()`); without that the mail promised an Undo the card refused.
- The decision in the channel says "… was published on the site" for such a publication too; one that carries words of the run lists what changed.
- The Undo writes `complete` alone, as the site's own taking back does, so a date somebody corrected since does not hold the post on the site. Status and date stay on the draft; published again, it keeps the first date.
- `ws_keeper_publication_undone($change, $now)` pauses the duty until a person presses "Go on"; the other duties go on. `ws_agent_undo_said()` calls it after a person's Undo, beside the lesson. Whoever takes one back another way calls it too.
- The mark is `undone` in the duties' marks (`ws_keeper_stops()`); `ws_keeper_paused_by()` tells person, undone and failed apart, `ws_keeper_paused_said()` in words.

Tests: `tests/site_keeper_publish_test.php`, `tests/site_keeper_look_after_test.php`.

Related: docs/memory/workspace/site-keeper-publish.md, docs/memory/workspace/site-keeper-look-after.md, docs/memory/workspace/site-keeper-report.md
