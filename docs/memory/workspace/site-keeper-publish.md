---
name: site-keeper-publish
description: What a duty of the Site keeper puts on the site by itself (site_keeper_publish.php): how many a day, the quiet hours, and the pause of the duty when a publication is taken back
---

## How many does a duty publish in a day?
- Its own figure in the permission, `publish_day`: 1 unless a person changes it, 20 at most (`WS_KEEPER_PUBLISH_DAY_MAX`). `ws_keeper_published_today()` counts from the journal what the duty applied by itself since the site's day began; one taken back still counts.
- A publication (`ws_keeper_publication()`) is `complete` turned on in a record of a form, a new record made live, or `page_publish`.

## Is it offered while "Jobs that cannot be undone" is off?
- Yes, with the collections it publishes in (`ws_keeper_publish_placed()`): the plan keeps `form.update.complete` (`WS_KEEPER_PUBLISH_NAME`) once `scope` names forms, else its card says that the collection was not found (note `place`). A publication left out for the switch meant that no new site could publish, as the switch is off there. The Permission step names the places.

## Does a publication send mail?
- No. A record the keeper made and completes itself sends none of the form's e-mails, starts no automatic campaign and announces no `form.submitted` (`ws_keeper_publishes_silently()`, `silent` of `pg_submitted_form_complete()`). A person who completes it sends them as always.

## A page published right after it was made?
- Its publication is asked while the making is still being written, so the journal names no page yet: `ws_assist_pn_making()` says whose it is, else the card said that the permission no longer covers it. The second check saw both in one (`ws_keeper_second_made()`). Its draft lies in the drafts' folder, so the named folder is compared with the one it goes to (`ws_assist_scope_reaches()`), for every assistant's job. A page a person saved since waits.

## And in the quiet hours?
- Nothing. The hours are the site's. A publication asked for in them is kept and written once when they end, every check asked again then, the day counted on the day it is written (`ws_keeper_held_act()`, `ws_keeper_hold()`, `site-keeper-second.md`). The second check is asked before, as nobody is left to ask when they end.
- Architect (2026-12-28): the ceiling is the duty's own figure, a sober default the person changes; publishing in the quiet hours is the duty's own choice.
- The figure is a person's: `ws_keeper_plan_over()` keeps what stood and takes none from the assistant's plan.

## What happens to an article that has to wait?
- The call is refused (`ws_keeper_publish_refused()`, log `why` `keeper_day`) and no proposal is kept, so the next run is told of the draft again (`site-keeper-posts.md`). Such a refusal does not count to the five that fail a run.
- After words from outside the proposal stays on its card, as a later run cannot take that draft for its own. In the trial week nothing is held here: a person decides anyway.
- Right before the write the figure is asked once more (`ws_keeper_held_more()`, code `day`); one over it then stays on its card for a person.

## What does taking one back do?
- `ws_keeper_publication_undone($change, $now)` pauses the duty until a person presses "Go on"; the other duties go on. `ws_agent_undo_said()` calls it after a person's Undo, beside the lesson. Whoever takes one back another way calls it too.
- The mark is `undone` in the duties' marks (`ws_keeper_stops()`); `ws_keeper_paused_by()` tells person, undone and failed apart, `ws_keeper_paused_said()` in words.

## Tried?
- On a sandbox (confirmed 1, 2026-12-28): the first of a day went live, the second waited, with three a day it went; one asked for in the quiet hours was written once after them, one touched meanwhile was not; an Undo paused the duty and "Go on" started it.

Tests: `tests/site_keeper_publish_test.php`.

Related: docs/memory/workspace/site-keeper-before.md, docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/site-keeper-report.md
