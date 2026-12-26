---
name: workspace-change-form-complete
description: What an assistant's or application's proposed change (kind form) does when it marks a submitted form complete: the screen's own function, a missing required field, the e-mails, the revision, the Undo
---

## What happens when a proposed change marks a submission complete?
- The change completes the record through `pg_submitted_form_complete()` (`includes/fn/submitted_form_list_edit.php`), the function of the "Convert Complete" button and the list's Status.
- Before #21399 `ws_change_write_form()` wrote the column itself: a record with an empty required field became complete, and no e-mail, campaign, `form.submitted` or application programme entry followed.
- The rest is in `includes/workspace/change_form_complete.php`, which `changes.php` loads where the kind `form` needs it.

## When is it refused?
- An empty required field refuses it with the function's words ("City is required."), nothing written, neither the status nor an answer. An answer given in the same change counts as filled (`pg_submitted_form_complete_missing()`, third argument).
- Asked when the change is proposed (Site API and MCP: 422), again before the write. A field emptied in between makes the card say "Could not be applied" with the reason.

## What does it send, and when nothing?
- What the screen's button sends, once: only the request that takes the record to complete sends (`pg_submitted_form_take_complete()`). A record already complete, or completed by somebody else since, sends nothing; other answers of the change are still written.
- The card says "Completing it sends the form's e-mails." when the form has any to send (`pg_submitted_form_completing_sends()`). A form whose fee is owed (`pg_form_finish_staff_owed()`) sends its own e-mails after the payment, so the line stays away unless a campaign starts.
- One change is one revision (source `workspace`).

## What does the Undo give back?
- The status and the answers. It sends nothing, asks for no required field, and its message says "What was sent when it was completed is not called back."

## Is a new submission the assistant makes the same?
- No: `ws_ai_agenda_form_write()` (`ai_agenda_kinds.php`) announces `form.submitted` and sends none of the form's e-mails (`pinegrap-ai-agenda-writes.md`).

Related: docs/memory/ui/list-table-quick-edit-submitted-forms.md, docs/memory/api/form-submitted-source.md, docs/memory/designer/typed-submission-fee.md
