---
name: site-keeper-reads-posts
description: read_posts in a Site keeper's job is no reading from outside when only staff or the keeper wrote every post it gave; how it is judged, what stays outside
---

## When does read_posts not count as a reading from outside?
- Architect (2026-12-28): opening the posts of a home does not make the run's result wait when only staff or this keeper wrote them, for the Site keeper's jobs alone, as `read_site` counts. A design template's samples and posts with no known author stay outside: their line (`saved_by_app`, `sample`) is written at any first save of a form with sample records, so it does not prove Pinegrap's own text.
- Which posts come is known once they are read: `ws_keeper_posts_judged()` holds the mark back for a clean run, and `ws_keeper_posts_inside()` is asked of what was read (`$state['posts_read']`) before the assistant has it. One post of another hand, a draft too, marks the run. A page of a folder of articles counts as in `site_content`.
- Comments never come with a post.
- The step "Permission" says under each duty that writes records which posts hold a publication back, and that one written anew by the team counts.

## What else stays as it was?
- Every other assistant's job is marked by `read_posts` before the read. A duty with the right to publish after reading the web is told the articles by title (`site-keeper-after-web-reads.md`).

Tests: `tests/site_keeper_site_text_test.php`.

Related: docs/memory/workspace/site-keeper-site-text.md, docs/memory/workspace/job-outside-words-mark.md, docs/memory/core/form-app-saves.md
