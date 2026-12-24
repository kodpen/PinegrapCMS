---
name: contact-merged-into
description: pg_contact_merged_into(): the contact a merged contact became, read from the audit trail; who asks it (a subscription link pressed after the merge), its limits, what still names the old number
module: contact_merged_into
---

## How is the contact that stayed found?
- `pg_contact_merged_into($id)` (`includes/fn/contact_merged_into.php`): the number itself while the contact exists, else the contact it was merged into, followed through later merges (10 at most); 0 when it was deleted.
- Read from `audit_log`: the merge writes a `delete` line for each contact merged away and, in the same request, a `merge` line for the one that stays, with `merged_ids` (`audit-trail-contacts.md`). Once the trail's keep period has removed the lines, the answer is 0.

## Who asks it?
- `confirm_subscription.php`: a double opt-in link names the contact of the form. Merged before the person pressed the link, it answered "This link cannot be used." and the yes was lost (#19087). Now the contact that stayed is subscribed, only when it has the signed address: the signature is still checked with the number in the link.

## What still names the old number?
- A `<#contact:N>` tag inside a Workspace message, task or note: `ws_refs` moves with the merge, the text does not, so it reads "Deleted record".
- A saved link to `edit_contact.php?id=N`.

## Tests?
- `tests/contact_merged_into_test.php`.

Related: docs/memory/core/contact-merge-hunt.md, docs/memory/core/form-double-opt-in.md
