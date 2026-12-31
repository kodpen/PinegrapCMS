---
name: site-keeper-second
description: The Site keeper's second check before a write (site_keeper_second.php), one mail a matter to a customer, and what the quiet hours hold and a tick writes (site_keeper_held.php)
---

## Which changes are checked a second time?
- All of tier 3 and every kind but the team's own (`team` and `room` of `ws_outside_texts_kinds()`) and `stock` (`ws_keeper_second_needed()`): a new kind is checked until somebody names it.
- Asked last, after the guard's other questions (`ws_keeper_held_why()`, from `ws_keeper_held_more()`), so a change the site refuses costs no check. While `WS_SITE_KEEPER_ALONE` is false nothing is written by itself and nothing is checked.

## What does the check see?
- It is a review of the box's "Second pair of eyes" (`workspace-flows-assist-second.md`): the same request and card, with a hand-over (`ws_keeper_second_text()`) and an answer by item of its own (`site-keeper-second-control.md`).
- The duty's text, the change field by field (kind, before, after), the kinds and numbers of the records the run opened. Not the assistant's reason, nor a visitor's words (the "before" of a comment or a submission), and no tool that reads. A customer's data is "changed" without its text, and waits for a person (`site-keeper-shown.md`).
- The site's Content rules (`ws_content_rules()`), which are the keeper's voice: one text and no second one.
- Of a publication the stored article (`ws_keeper_second_article()`), while the record holds what the keeper wrote: "complete: true" alone told nothing and was held.
- A change of more than 40,000 characters is not shown in part: it is held.
- All of it but the duty and the Content rules reaches it as a tool's answer (`site-keeper-brief-apart.md`).
- The words of its pictures: `site-keeper-second-pictures.md`.
- After a reading from the web the facts of the run with their quotes: `site-keeper-second-facts.md`.

## What if it says no, or nothing?
- `ws_keeper_words_said()` leaves its answer as it is: it names the items by a code, which the run never read, so its lines were taken out and every change was held.
- The change waits for a person with "Held by the second check." and the reason in its row. A failure, no answer and an unclear one are a no. One second try: `site-keeper-second-try.md`.

## Who checks, and who pays?
- Architect (2026-12-27): the keeper's own assistant with an empty context; another one only by a setting (`ws_keeper_second_save()`), as nobody chose to spend another key. It counts on the keeper's share, whichever it is.
- An outside agent (`agent:<id>`) never checks its own work, which nobody could rely on: the one the setting names does, else Pinegrap AI, else the first connected assistant that can answer (`ws_keeper_second_assistant()`). With none of them the change waits for a person with that reason (`unchecked`), and no check is asked.

## Does a customer hear twice?
- `ws_keeper_mailed_already()`: the same act on the same record, read from the keeper's own changes, is not done again. No area of a duty holds an act that mails a customer; a test is red once one does.

## What do the quiet hours hold?
- A publication (`page_publish`, a new record, a new page that publishes) and a customer's mail (`ws_keeper_held_act()`). A change of a text that is online already is not held.
- Architect (2026-12-27): held with its time (row `ws_site_keeper_held`) and written at the first tick after it (`ws_keeper_held_apply()` in `ws_scheduled_run()`) through the same door, every guard asked again; else it stays a proposal with its reason. Its job waits meanwhile, and is over when the job's decision time ends first.

## What was tried?
- Sandbox, stand-in provider (confirmed 1, 2026-12-27): a title let through, held, and held on an unclear answer; a change held by quiet hours written once at their end, and left when a person had changed the page. A title stood in for the publication there.

Tests: `tests/site_keeper_second_test.php`.
Related: docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/site-keeper-report.md
