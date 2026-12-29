---
name: site-keeper-mysql-trial
description: The Site keeper run on MySQL 8.0 and 8.4 beside MariaDB, from the set-up to a publication, its Undo, a pause and the summary's mail: the same rows and mails, and how it was tried
---

## Does the Site keeper work on MySQL?
- Yes, as on MariaDB. Tried on 8.0.46, 8.4.10 and MariaDB 10.11 (confirmed 1, 2026-12-28), on development at `1a295652e3` joined with #22709, #22775, #22813 and #22852, `WS_SITE_KEEPER_OPEN` and `WS_SITE_KEEPER_ALONE` true in the sandbox's `data/config.php`.
- Three copies of one new site went the same way: set-up, plan, permission, a draft, the second check, its publication, "Undo this run", "Go on", a second article undone on its card, pause and resume of the duty and of the keeper, the test mail and the daily summary, the keeper's screen at 1300 px and 390 px.

## What was compared?
- Every table (504, about 17,800 rows), the text of 33 screens and answers, and all five mails. Different were only reference codes, a run's seconds, page timings and sign-ins.
- No statement failed on MySQL. Turkish letters and an emoji in title, summary, text and address stood the same.
- A visitor got 404 for the draft, the article once published, and 404 again after each Undo. The keeper did not run while the duty or the keeper was paused.

## How is such a run set up?
- A stand-in model over HTTPS (`WS_AI_ENDPOINT`, `CURL_CA_BUNDLE`), set before the first page is opened. Its `/license` answer needs `ai.enabled` and `ai.daily_tokens`, else the keeper says that the assistant's allowance could not be read and starts nothing.
- The form must be a collection (`custom_form_pages.collection`), a channel must exist, and the site's address must be the one it is served at, else the look at a publication ends "not looked at".
- `php job.php --now` skips the start wait of up to 40 seconds (`includes/cron_start_wait.php`).

## What was not tried?
- A real model, an article written from the web, another duty than the blog's, the trial week, an application agent.

Related: docs/memory/workspace/site-keeper-publish.md, docs/memory/workspace/site-keeper-proofs.md, docs/memory/platform/mysql-updated-site-trial.md
