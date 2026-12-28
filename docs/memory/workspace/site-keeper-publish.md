---
name: site-keeper-publish
description: What a duty of the Site keeper puts on the site by itself (site_keeper_publish.php): how many a day, the quiet hours, and the pause of the duty when a publication is taken back
---

## How many does a duty publish in a day?
- Its own figure in the permission, `publish_day`: 1 unless a person changes it, 20 at most (`WS_KEEPER_PUBLISH_DAY_MAX`). `ws_keeper_published_today()` counts from the journal what the duty applied by itself since the site's day began; one taken back still counts.
- A publication (`ws_keeper_publication()`) is `complete` turned on in a record of a form, a new record made live, or `page_publish`.

## And in the quiet hours?
- Nothing. The hours are the site's. A publication asked for in them is kept and written once when they end, every check asked again then, the day counted on the day it is written (`ws_keeper_held_act()`, `ws_keeper_hold()`, `site-keeper-second.md`). The second check is asked before, as nobody is left to ask when they end.
- Architect (2026-12-28): the ceiling is the duty's own figure, a sober default the person changes; publishing in the quiet hours is the duty's own choice.
- The figure is a person's: `ws_keeper_plan_over()` keeps what stood and takes none from the assistant's plan.

## What happens to an article that has to wait?
- The call is refused (`ws_keeper_publish_refused()`, log `why` `keeper_day`) and no proposal is kept, so the next run is told of the draft again (`site-keeper-posts.md`). Such a refusal does not count to the five that fail a run.
- After words from outside the proposal stays on its card, as a later run cannot take that draft for its own. In the trial week nothing is held here: a person decides anyway.
- Right before the write the figure is asked once more (`ws_keeper_held_more()`, code `day`); one over it then stays on its card for a person.

## Who changes the figure?
- The person who gives the permission, under the duty's switches ("How many I publish by myself in a day"), shown for a duty that may publish by itself (`ws_keeper_duty_publishes()`). It is sent beside what is taken (`off.duties[key].publish_day`) and set by `ws_keeper_plan_figures()`.
- Below it, on a site with an application, a writing duty says that a post one of them may have written makes what it publishes wait (`site-keeper-site-text.md`).

## When is a publication told?
- After it was looked at as a visitor (`ws_keeper_look_tell()`): `ws_keeper_publication_told()` mails that it stands, was taken back or is broken and stays. After words from outside always, whatever the duty's report says; else where the duty tells at once.
- Architect (2026-12-28): the mail for an article written from the web goes out at once, whatever the person chose for the summary, and the one press that takes it back also pauses the duty.
- A mail the server refuses is kept on Communication > Sends: nobody tells of a publication twice.

## What does taking one back do?
- A person's press is the Undo on the change's card. Completing a record has none otherwise, as it writes to people; `ws_agent_undo_reverse()` gives one for a post the keeper published by itself (`ws_keeper_publication_own()`).
- `ws_keeper_publication_undone($change, $now)` pauses the duty until a person presses "Go on"; the other duties go on. `ws_agent_undo_said()` calls it after a person's Undo, beside the lesson. Whoever takes one back another way calls it too.
- The mark is `undone` in the duties' marks (`ws_keeper_stops()`); `ws_keeper_paused_by()` tells person, undone and failed apart, `ws_keeper_paused_said()` in words.

## Tried?
- On a sandbox (confirmed 1, 2026-12-28): the first of a day went live, the second waited, with three a day it went; one asked for in the quiet hours was written once after them, one touched meanwhile was not; an Undo paused the duty and "Go on" started it.

Tests: `tests/site_keeper_publish_test.php`.

Related: docs/memory/workspace/site-keeper-before.md, docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/site-keeper-report.md
