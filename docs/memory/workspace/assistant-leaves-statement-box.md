---
name: assistant-leaves-statement-box
description: A required box a person ticks about themselves ("I wrote this article myself") is left empty when an assistant or the Site keeper completes a record; which box, which doors ask, where it is said
module: submitted_form_list_edit
---

## Does an assistant tick "I wrote this article myself"?
- Never, and it is not asked for it: the record is completed with the box empty (decision, 2026-12-28). The templates (News, Long-Read Magazine, Social Community) keep the box required, as it protects the site against a contributor.
- Until then the box refused every publication by an assistant or the Site keeper on those sites.

## Which box is it?
- `pg_submitted_form_statements()` says it: a required check box with one option. A required choice of several is asked for as any field.

## Who is still asked for it?
- The page, the panel's Convert Complete and Status, the API, a flow's change box, a scheduled action, what a person types, and a new submission an assistant makes complete: its refusal tells the way on, to add it with `complete: false` and complete it afterwards.
- `by_assistant` on the record of a change lifts it; `ws_changes_input()` and `ws_change_apply_record_check()` set it, and a write without it asks.

## A required file is left out: what is an assistant told?
- The refusal names the way: `files: {"cv": {"id": FILE_ID}}`, one of the site's files (`ws_change_form_file_road()`). A file is no answer.

## Where is it said that the box stayed empty?
- Before: the waiting card names it (`ws_change_form_complete_warning()`), beside the e-mails that go out. A flow's card does not, as a flow is asked for the box.
- Once, by the box's label, when the record is completed: in the job's record (line `box_left`), for a change without a job in its decision. A box the person had ticked is not named.
