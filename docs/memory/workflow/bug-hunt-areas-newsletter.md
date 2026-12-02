---
name: bug-hunt-areas-newsletter
description: Bug hunt of newsletter sign-up and contact group subscriptions (2026-12-02): two consent faults fixed (a form's new contact, the contact import), what read clean, the screens on a sandbox, what was left for a decision
module: custom_form
---

## What was the area, and what was read?
- Newsletter sign-up and list subscriptions: `custom_form.php`'s contact and group part, `includes/fn/form_subscription.php`, `confirm_subscription.php`, `email_preferences.php`, `get_email_preferences.php`, the `email_preferences` widget (`includes/fn/widgets_account.php`), the one-click unsubscribe and List-Unsubscribe headers, `includes/fn/email_campaign_recipients.php`, `view_contact_groups.php`, `edit_contact_group.php`, `import_contacts.php`, `includes/import/write_contact.php`, the checkout's opt-in box.

## What was fixed?
- A form sent by an address that turned off all e-mail opted it in again: each submission of a visitor who is not signed in makes a new contact, and `contacts.opt_in` starts at 1. Now the new contact takes the opt-out of the address's other contacts (`pg_cf_new_contact_keep_opt_out()`), unless the form asked the opt-in question or its own group is a mailing list (e-mail subscription on): a sign-up to a list is asking for mail again.
- Contact import (Import Contacts, "import all") of an address that left a mailing list put it back on the list: the new contact had no `opt_in` row, read as subscribed. Now it gets a row of 0 for each list it is imported into that the address left (`pg_contact_import_list_opt_outs()`).
- Tests: `tests/custom_form_opt_out_test.php`, `tests/contact_import_test.php`.

## What read clean?
- Double opt-in: signed link, GET shows a button, POST confirms, one pending row and one mail a day, second press, expired and invalid links, the global opt-out note (`core/form-double-opt-in.md`). Run on the sandbox end to end.
- Preferences: signed link per address, closed lists only for members, writes only the controls a widget drew, consent rows once. One-click unsubscribe: signature, all contacts of the address, one refusal row.
- Campaign pick: commercial reads `contacts.opt_in` and the list's row; Opt-In off on Create Contact is the owner's (`decisions-made-product-136.md`).

## Screens on a sandbox
- Sign-up form, confirmation page, designed and legacy preferences pages, All Contact Groups, Edit Contact Group, Create Contact Group, Edit Contact at 1440 and 390 px, light and dark: no overflow, no script error, no breakage. The site theme draws no dark look of its own.

## What was left for a decision?
- A single opt-in form (no double opt-in) for a list the person left on the preferences screen: a signed-in visitor's contact joins again but its `opt_in` row stays 0, so nothing comes; a visitor not signed in gets a new contact and the mail. Should a form sign-up rewrite the row to 1?
- A visitor not signed in may change the address on the preferences page through the link without proving the new address.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/form-double-opt-in.md, docs/memory/core/email-campaign-send-opt-out.md
