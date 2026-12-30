---
name: keeper-cover-left-told
description: What the Site keeper says when an article has no cover, or its cover has no logo: the reasons, where they are kept, the run's sentence and the mail of a published article (#23661)
---

## Where does the keeper say that an article has no cover?
- At the head of the run's sentence (`ws_assist_words_renew()`), so on its card and its run, and as a line under the article in the mail that tells of its publication (`ws_keeper_made_left()`, key `left` of an item).
- The mail reads the job that wrote the article, which may be an earlier run than the one that published it. Once somebody gave the article a file, the mail names no missing cover.

## Which reasons are there?
- A picture was given and refused: `pictures_left` in the job's config with its reason. At the proposal the reason is written for the assistant in English, so people read one of two sentences of the site's own (`ws_assist_rn_left_why()`); at the job's own write it is the site's `lang()` sentence.
- None was given though the duty asks for a picture: `said.undrawn` = `server` (it draws nothing), `spent` (no allowance), `failed` (the drawing was refused) or `none` (`ws_assist_making_missing()`, sentences in `ws_assist_making_missing_said()`). `ws_assist_making_refused_keep()` keeps the last refusal as `making_refused`, for the keeper's jobs alone.
- One reason is said, not two: a refused picture hides `failed`, `spent` and `none`.

## When does it say that the logo is missing?
- The duty's words name a logo ("no logo", "logosuz" name none: `ws_assist_making_logo_named()`), the duty was allowed without the area `files`, and a new record of the run has a file. Kept as `said.no_logo`.
- It names the permission "Files: read" and the way to it: the areas of a duty come from its words, and the step "Permission" can only take one away. So the person presses "Change" beside "Permission" and writes in the duty that the logo is taken from Files.

## What is not told?
- The mail about changes that wait for a person does not name the missing cover; the run's sentence and card do.
- Nothing of the assistant's own words goes into these sentences.

Tests: `tests/job_post_with_cover_test.php`, `tests/site_keeper_report_made_test.php`.

Related: docs/memory/workspace/keeper-server-draws-no-cover.md, docs/memory/workspace/job-post-with-cover.md, docs/memory/workspace/site-keeper-report-made.md
