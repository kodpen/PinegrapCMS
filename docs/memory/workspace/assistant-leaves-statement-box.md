---
name: assistant-leaves-statement-box
description: A required box a person ticks about themselves ("I wrote this article myself") is left empty when an assistant or the Site keeper completes a record; which box, which doors ask, where it is said
module: submitted_form_list_edit
---

## Does an assistant tick "I wrote this article myself"?
- Never, at any door, also not when its instruction says so: nobody ticks a consent or a statement for another. It is not asked for it either: the record is completed with the box empty (architect, 2026-12-28). The templates (News, Long-Read Magazine, Social Community) keep the box required, as it protects the site against a contributor.
- Until then the box refused every publication by an assistant or the Site keeper on those sites.

## Which box is it?
- `pg_submitted_form_statements()` says it: a required check box with one option. A yes/no fact and one of several choices are no statement; a required choice of several is asked for as any field. The ready templates hold no optional box with one option.
- In a change no check box is filled (`ws_answer_fills()`); `draft_post` and its API route refuse a box with one option, required or not (`ws_ai_posts_box_refusal()`). A person's flow box "Write a post" writes what the person set.
- `fill_screen` neither ticks nor clears one on a record's or an order's answers (`ws_ai_fill_look_of()` marks it, `ws_ai_fill_check()` refuses it, for every road that fills); the model names it as the person's to tick.
- On Create and Edit Contact `fill_screen` writes no yes into `opt_in` or a mailing group's opt-in (`ws_ai_fill_opt_in_stands()`); a no and "Not asked yet" go through.
- Architect (2026-12-28): where a fill puts a contact into a mailing group, that group's opt-in, which the screen draws switched on, is turned off (`mailingSwitch()` in `pg_assistant_fill.js`) and the model says so (`unsure`). Not for a contact already in the group as the screen opened; Undo turns it on again, so a person who adds the group by hand finds the screen's own default.

## Who is still asked for it?
- The page, the panel's Convert Complete and Status, the API, a flow's change box, a scheduled action, what a person types, and a new submission an assistant makes complete: its refusal tells the way on, to add it with `complete: false` and complete it afterwards.
- `by_assistant` on the record of a change lifts it; `ws_changes_input()` and `ws_change_apply_record_check()` set it, and a write without it asks.

## A required file is left out: what is an assistant told?
- The refusal names the way: `files: {"cv": {"id": FILE_ID}}`, one of the site's files (`ws_change_form_file_road()`). A file is no answer.

## Where is it said that the box stayed empty?
- Before: the waiting card names it (`ws_change_form_complete_warning()`), beside the e-mails that go out. A flow's card does not, as a flow is asked for the box.
- Once, by the box's label, when the record is completed: in the job's record (line `box_left`), for a change without a job in its decision. A box the person had ticked is not named.
- The Site keeper's mail at once names the record by kind and number, not the label (`box_left`, `ws_keeper_tell_changes()`).

- The look after a publication (`ws_after_look_post()`) does not count it as an empty required field; it took the article back and paused the duty.

## What do readers of the box see?
- No answer is stored, so a list, a record page and an export show it empty, and a flow's condition or table cell reads it as not given.
