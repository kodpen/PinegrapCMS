---
name: site-keeper-site-text
description: Which published posts of the site are no reading from outside for the Site keeper (site_keeper_site_text.php), how that is proved, and the narrowed content list
---

## Which posts count as inside?
- A published record of a form whose text only staff or this keeper wrote. What a visitor can write and what an application changed stay outside (`job-outside-words-mark.md`). Opening an inside post does not mark the run, so it may add a link to it or renew it by itself where the permission allows.
- Architect (2026-12-28): inside is a published post or page whose text only staff or this keeper wrote; what a visitor can write and what an application changed stay outside.

## How is it proved?
- `ws_keeper_site_text_holds()` (pure), its facts read anew by `ws_keeper_site_texts($ids)`. What cannot be proved is outside. `read_posts` asks less: known to be another hand's (`site-keeper-reads-posts.md`).
- Author, last editor and form editor are staff (role below 3) or the keeper; none of the columns a form sent from the site fills (IP address, contact, order, referrer, tracking code); no audit line that it was given to an account; no revision by the API or by a member.
- Each change of it in the journal is this keeper's, from a run that read nothing from outside. Its proposal applied by a person counts too. Any other assistant's change makes it outside.
- An application, an assistant (`draft_post` too), a design's sample and a list import leave their own line (`docs/memory/core/form-app-saves.md`): a post with one is outside, and so is one the site importer brought.
- Before those lines began nothing told such a save apart: a post made or saved between the first application's day (`api_apps`, `api_devices`, those deleted since) and `pg_form_app_saves_since()` is outside.
- The keeper's name on a record proves nothing; its line in the journal does (architect, 2026-12-28). Without one the post is outside and its title is not told.
- A post that still holds what the keeper stored last (`wrote.rows`) needs no look at the applications.

## What does the run see of the content list?
- `read_site` `site_content` in a clean run comes narrowed by `pg_site_content_narrow()`, set for that one reading: inside records and pages no application changed, by title, address and description, with a line that others may exist. The index's drawn text and its key words are left out, as a comment under a post stands in them.
- Narrowed only for a duty with an area on "apply", without the switch `outside_texts` and before anything from outside was read (`ws_keeper_run_clean()`). Any other run gets the whole list and is marked, as before.
- `find_post_homes` comes without `about` there: the titles beside a subject may be a visitor's. The refusal of a second article names the address alone for the same reason.

## What does it not see?
- A text staff pasted, or took from an assistant's suggestion in the edit screen, counts as staff's.
- An application deleted longer ago than the audit trail is kept, or while the trail was off.
- On a site that had an application before the lines began, staff's posts of that time stay outside until staff write them anew; the keeper's own are inside.

## Tried?
- On a sandbox (confirmed 1, 2026-12-28): an untouched staff post got its link by itself; with any of eleven other hands in it, a post from a chat with Pinegrap AI too, or a comment or a web page read beside it, the change waited.

Tests: `tests/site_keeper_site_text_test.php`, `tests/site_content_test.php`.

Related: docs/memory/workspace/site-keeper-reads-posts.md, docs/memory/workspace/site-keeper-own-draft.md, docs/memory/workspace/site-content-reading.md, docs/memory/workspace/site-keeper-articles.md
