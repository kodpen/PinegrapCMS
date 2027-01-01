---
name: ai-buttons-share-the-places
description: A pressed AI button takes one of the site's three places for a request that waits for a model (pg_ai_press()) or is refused at once; flows and jobs wait for their next round (#24317)
module: ai_write, site_plan, site_banner, document_sort, sketch_ai
---

## What was the symptom?
- Five people press "Write with AI" at one moment on a host with five PHP workers, and the model takes 12 s: the home page waited 10.6 s. Now three are asked, two refused within a second, and the home page takes 0.13 s (sandbox, nginx and PHP-FPM, 2027-01-01).

## Where is the place taken?
- `pg_ai_chat()` (`includes/translate/engine_ai.php`) takes it itself for its one call, so no caller goes past it. With none left it answers `ok` false, `busy` true and the sentence (`pg_ai_busy_words()`), and asks nothing.
- A button that costs a draft of the day goes through `pg_ai_press()`: place, then the day's draft, the session let go, the call. Its `stop` says `busy` or `cap`. Doors: "Write with AI", the plan of pages, the banner, "Sort it for me", the Sketch tool.
- The status draft, "Sum up what I missed", /recap and the Site keeper's plan cost no draft and show the same sentence.
- A request that holds a place already (an assistant that drafts a scheduled action) goes on in it: a process holds one.
- A new button calls `pg_ai_press()`; a new job reads `busy` and leaves its work where it was.

## How is a place given back?
- In a `finally`, for an answer, an error and a thrown one. A request whose visitor went away keeps its worker, and so its place, until the call ends. A killed worker's lock goes with the process (tried with kill -9 on three).

## What do jobs do without a place?
- Box "Ask Pinegrap AI" and "Write a post": `ws_step_ai_put_off()`, the next look in 60 s, no try counted.
- Suggestion on a new e-mail conversation, and the rule from dismissed proposals: a row of `config_text` each (`ws_ai_later_mail_<id>`, `ws_ai_later_rule_<id>`, `includes/workspace/ai_later.php`). `workspace_mail_job.php` and `workspace_recurring_job.php` take up five a round; the request that deletes the row does the work, so never twice.
- Translations: the run answers `busy`, the texts stay waiting, the screen asks again after 5 s.
- Texts of a bulk change: `busy`, no try counted. The Site keeper's check of a news entry: asked again after 60 s.
- The morning task e-mail goes out on time with its counted list and without Pinegrap AI's sentences, as when its 150 seconds are used up (`WS_RECAP_MAIL_AI_BUDGET`).

Tests: `tests/ai_press_places_test.php`.

Related: docs/memory/workspace/assistants-waited-for-at-once.md, docs/memory/ui/ai-write.md, docs/memory/workspace/mail-triage.md, docs/memory/platform/answer-first-lsphp.md
