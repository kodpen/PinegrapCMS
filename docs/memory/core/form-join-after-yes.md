---
name: form-join-after-yes
description: A single opt-in form writes the sign-up's yes (contacts.opt_in, the list's opt_in row) before the contact joins the group, so the commercial "joined a contact group" mail is made
module: form_gives
---

## Why did a single opt-in sign-up get no welcome mail?
- A commercial "joined a contact group" campaign profile reads `contacts.opt_in` and the list's `opt_in` row at the moment the join is announced (`create_auto_email_campaigns()`), and the join is announced once. The yes stood after the group loop of `pg_form_contact_part()`, so a contact whose e-mail was off joined at 0 and nothing made the mail later (#21037).
- Met by a form with a fee (the contact is made at the send, the group comes with the payment) and by a signed-in member whose e-mail was off.

## What is the order now?
- The sign-up's yes first, then the group loop with its announcements. With double opt-in the press does the same (`pg_fs_confirm()`).

Related: docs/memory/core/form-single-opt-in-resubscribe.md, docs/memory/core/double-opt-in-yes-at-confirmation.md, docs/memory/designer/custom-form-fee-gives.md
