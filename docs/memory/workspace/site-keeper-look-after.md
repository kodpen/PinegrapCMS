---
name: site-keeper-look-after
description: After a run of the Site keeper published a post or a page, the site opens it as a signed-out visitor; the run mends once, else the publication is taken back by its own Undo
---

## What is looked at after the Site keeper publishes?
- `ws_keeper_look_after()` (`site_keeper_look_after.php`), asked by `ws_assist_job_settle()` before a job ends: the site, not the assistant, opens the address over HTTP with no cookie, under Pinegrap's own user agent, which no statistics count and the firewall lets through.
- Faults: a status of 400 and above (a 5xx is asked twice), nothing between header and footer, a post without its text, a picture of the site that does not open (never one of the header, the footer or another page's card), a translated address in error, and the findings of `change_after_look.php`.
- Kept by change in the job's config, `keeper_looks`, and in its log as `visited`. A fault is a code, an address or a field's name, and a count: never a word of the page. An address keeps only the characters an address is written with.

## What happens to a broken publication?
- The first time the job gets one more request, told only what is broken; until it answers `ws_keeper_look_mend_refused()` lets it write that record alone. The first answer's words stay on the card.
- Architect (2026-12-28): mending the article just published and taking it back are part of that publication, so a run that read words from outside may do both (`ws_keeper_look_mend_is()`).
- There is no look before: a page drawn for the run holds other people's words too, and a run that read them publishes nothing. It reads its draft as a record.
- Broken still, it is taken back by the change's Undo: a draft again, nothing lost. The run's report says what a visitor met there. A later run does not publish it again by itself (`broken` in `ws_keeper_apply_why()`); a person does.
- `ws_keeper_look_tell()` is the one place that mails of a publication, one in order too (`site-keeper-publish.md`). The site's own take-back leaves no lesson (`ws_keeper_lesson()` keeps a person's alone); a post is opened again by `ws_keeper_look_back()`.

## What if the run cannot mend?
- Decided by code, with no assistant: ceiling, day's share, pause, a failed or cancelled run, a list, an outside agent. It is looked at and taken back at once.
- A cancelled run never passes the settling: the general job's part `site_keeper_published` looks at one such job a minute for a day, a paused keeper's too.

## Whose change is never touched?
- What a person applied, undid, edited or has open in the editor, or another job wrote since (`ws_keeper_look_hand()`, asked after the page was opened): it is left and the report says so.

## What is only told and left on the site?
- What cannot be seen from the server: a sign-in or a server password, maintenance mode, no answer in time or not the site's own, a page its visitor's own steps or a record fill, a post no public page shows, and a site or a language whose home page is in error too.

## Why has the Undo a way back of its own?
- Completing a post has no Undo for a person, and publishing a page asks a designer's right, which the keeper has not. `ws_agent_change_undo()` takes the way back from the site alone, for a page or a post the keeper's own run published (`ws_agent_undo_by_site()`).

## What is known and left?
- A classic record page answers for its records by `?r=` alone; their names stand under the list page. `api_form_submission_url()` gives `/<record page>/<name>` there, which is a 404, so the look does not use the name.
- A site on one PHP worker, a front server's own error, another site under the name: `site-keeper-look-own-answer.md`.
- A keeper that was removed is not looked after: nobody is left to act for.

Tests: `tests/site_keeper_look_after_test.php`. Tried on a sandbox with made-up posts (confirmed 1, 2026-12-28).

Related: docs/memory/workspace/site-keeper-alone.md, docs/memory/workspace/assistant-reads-drawn-page.md
