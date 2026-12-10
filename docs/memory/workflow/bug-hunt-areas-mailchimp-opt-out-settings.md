---
name: bug-hunt-areas-mailchimp-opt-out-settings
description: Bug hunt of Mailchimp opt-out helpers and settings save (2026-12-10): store of another list, unreadable sync numbers, opt-out record kept across a list change
module: mailchimp_settings
---

## What was the area, and what was read?
- `includes/fn/mailchimp_opt_out.php`, `includes/fn/mailchimp_settings.php`, `includes/fn/mailchimp_key.php` and their tests; `mailchimp.php`'s opt-out step and `connections.php`'s save read only.

## What was fixed?
- A Store ID of a store linked to another list passed the check: orders went to the old list, opt-outs to the new one. Now refused on Store ID (`ui/connections-mailchimp-page.md`).
- Historical Sync or Limit Sync with letters or a sign was saved as 0, all history or no limit. Now refused (`ui/connections-mailchimp-page.md`).
- A changed List ID kept the opt-out record of the old audience, so the new one never got those opt-outs. Now dropped (`api/mailchimp-site-opt-out.md`).

## What read clean?
- The data center check and key masking (`core/mailchimp-key-kept.md`); the empty key box keeping the key; the member hash; PATCH, never PUT; the record's row format and pruning; the batch; the 404 reading; the opt-out query's index on `contacts.email_address`.

## What was left, and why?
- The store check reads `mailchimp_response['status']` without a guard when cURL fails: a PHP warning only, the field is still refused.
- List and Store IDs go into request paths unencoded; a typed `?` or `/` could pass the check. Only on an admin typo; not fixed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-mailchimp.md
