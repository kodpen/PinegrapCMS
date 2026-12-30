---
name: keeper-server-draws-no-cover
description: The Site keeper on a server that draws nothing (no Imagick, a failed check, a pause): what the set-up says once, what a run's sentence begins with, when it says nothing
---

## What does the set-up say?
- The step "Duties" says once, under the ready duties, that this server draws no covers and a post is made without one; while drawing is paused, that it is tried again within a day (`ws_keeper_setup_duties_html()`, cause from `ws_assist_making_cause()`).

## What does a run say?
- Its sentence, on its card and in the mail, begins with "This server drew no cover, so what was written has none." when its duty asks for a picture and a new record it proposed has none (`ws_assist_making_missing()`, kept as `undrawn` beside the job's words). The record is made all the same.
- Every other reason a cover is missing for, and a missing logo: `keeper-cover-left-told.md`.
- Nothing where a free photo took the cover's place, where no picture was asked for, and for a job that is not the keeper's: its box says it under Permissions (`ws_assist_making_offer_text()`).

Tests: `tests/job_post_with_cover_test.php`, `tests/site_keeper_screen_test.php`.

Related: docs/memory/workspace/keeper-cover-left-told.md, docs/memory/workspace/job-post-with-cover.md, docs/memory/workspace/keeper-setup-screen.md
