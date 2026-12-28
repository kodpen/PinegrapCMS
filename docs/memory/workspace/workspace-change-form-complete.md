---
name: workspace-change-form-complete
description: An assistant's or application's change (kind form) that completes a submitted form: a person applies it, the screen's own function, an empty required field, what its card names, no Undo
---

## What happens when a proposed change marks a submission complete?
- The change completes the record through `pg_submitted_form_complete()` (`includes/fn/submitted_form_list_edit.php`), the function of the "Convert Complete" button and the list's Status.
- Before #21399 `ws_change_write_form()` wrote the column itself: a record with an empty required field became complete, and no e-mail, campaign, `form.submitted` or application programme entry followed.
- The rest is in `includes/workspace/change_form_complete.php`, which `changes.php` loads where the kind `form` needs it.

## When is it refused?
- An empty required field refuses it with the function's words ("City is required."), nothing written, neither the status nor an answer. An answer or an upload field's file given in the same change counts as filled (`pg_submitted_form_complete_missing()`, third argument); the file is written after the check, in the same revision.
- Asked when the change is proposed (Site API and MCP: 422), again before the write. A field emptied in between makes the card say "Could not be applied" with the reason.

## Is a person's statement ("I wrote this article myself") asked for?
- Not of an assistant or the Site keeper. Neither ever ticks it: the box stays empty in the record, which is completed all the same (decision, 2026-12-28: the templates keep the box required, as it protects the site against a contributor).
- Which box: `pg_submitted_form_statements()`, a required check box with one option. Said once by its label: in the job's record (`box_left`), without a job in the decision.
- `by_assistant` on the change's record says who completes. A flow's change box, a scheduled action, a person's typing, the page, Convert Complete, the API and a new submission are asked for it as before.

## Who applies it?
- A person, with a press: a change that writes to people is asked of a person. Completing is tier 3 (`agent-risk-tiers.md`), a new submission made complete too, whatever the form's settings.
- `ws_change_form_finishes()` says which change that is; the proposal, a job, a scheduled action and a flow's change box (`workspace-flows-member-change.md`) ask it.
- A scheduled action with such a step is refused at the save, which names the way that works: a flow's "Change a record" box with a channel. One kept from before asks at its hour: `workspace-scheduled-ask.md`.
- `ws_change_write()` refuses it for whatever runs by itself (`$as_job`), unless a person approved that change (`'approved'`).

## Is setting it back to incomplete the same?
- Not where it runs by itself, and that is meant: it sends nothing. An assistant's job asks a person for it (the tier goes by the field `complete`); a flow's change box and a scheduled action write it without asking.
- Its card says "It is set back to incomplete. Nothing is sent."

## What does it send, and when nothing?
- What the screen's button sends, once: only the request that takes the record to complete sends (`pg_submitted_form_take_complete()`). A record already complete, or completed by somebody else since, sends nothing; other answers of the change are still written.
- The card names it before the press, counts and kinds without an address (`pg_submitted_form_completing_sends()`): "1 e-mail goes to the visitor.", "1 e-mail goes to 2 staff addresses.", "The form's automatic campaigns start.". A form with none to send has no line.
- While the record's fee is owed (`pg_form_finish_staff_owed()`, or a fee order not paid yet) no campaign is named: a "custom form submitted" campaign of a form with a fee starts once, when the record is marked paid. A paid record, or one with nothing to pay, names it. The form's own e-mails wait for the payment too when completing writes the fee's order.
- One change is one revision (source `workspace`).

## Has it an Undo?
- No, as no tier 3 change has. The result says "To open the submission again, use Convert Incomplete on its own screen."

## Is a new submission the assistant makes the same?
- No: `ws_ai_agenda_form_write()` (`ai_agenda_kinds.php`) announces `form.submitted` and sends none of the form's e-mails (`pinegrap-ai-agenda-writes.md`). Its card says "It is added as complete. No notification e-mail goes out."; one saved for later has no line.

Related: docs/memory/workspace/workspace-scheduled-ask.md, docs/memory/ui/list-table-quick-edit-submitted-forms.md, docs/memory/api/form-submitted-source.md, docs/memory/designer/typed-submission-fee.md
