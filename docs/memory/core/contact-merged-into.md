---
name: contact-merged-into
description: pg_contact_merged_into(): the contact a merged contact became, read from the audit trail; who asks it (a subscription link, a Workspace tag, an old contact link) and its limits
module: contact_merged_into
---

## How is the contact that stayed found?
- `pg_contact_merged_into($id)` (`includes/fn/contact_merged_into.php`): the number itself while the contact exists, else the contact it was merged into, followed through later merges (10 at most); 0 when it was deleted.
- Read from `audit_log`: the merge writes a `delete` line for each contact merged away and, in the same request, a `merge` line for the one that stays, with `merged_ids` (`audit-trail-contacts.md`). Once the trail's keep period has removed the lines, the answer is 0.

## Who asks it?
- `confirm_subscription.php`: a double opt-in link names the contact of the form. Merged before the person pressed the link, it answered "This link cannot be used." and the yes was lost (#19087). Now the contact that stayed is subscribed, only when it has the signed address: the signature is still checked with the number in the link.

- A `<#contact:N>` tag in a Workspace message, task, note or table row (#19145): `ws_refs_resolve()` shows the contact that stayed, under the number the text holds, instead of "Deleted record". The right is asked for the contact that stayed; without it the tag reads "Contact", as any contact the person may not open.
- Saving such a text again: `ws_ref_tokens_stayed()` in `ws_refs_store()` and `ws_ref_source_write()` writes the contact that stayed, so the text stays in its history. The text itself keeps the old number.
- `edit_contact.php?id=N` (a GET): sent on to the contact that stayed for whoever may open it; anybody else gets the 404 of a contact that is not there.

## Tests?
- `tests/contact_merged_into_test.php`, `tests/contact_merged_tag_test.php`.

Related: docs/memory/core/contact-merge-hunt.md, docs/memory/core/form-double-opt-in.md
