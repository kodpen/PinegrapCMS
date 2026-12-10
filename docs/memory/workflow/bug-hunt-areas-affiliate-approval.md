---
name: bug-hunt-areas-affiliate-approval
description: Bug hunt of the Approve Affiliate screen and the referral source screens (2026-12-10): three faults fixed, what read clean
---

## What was the area?
- The Approve Affiliate screen (`approve_affiliate.php`, `includes/forms/approve_affiliate_form.php`, opened from the affiliate request e-mail) with `pg_affiliate_approve()`, and the referral source screens (`add_referral_source.php`, `edit_referral_source.php`, `includes/forms/referral_source_form.php`, the list quick edit `includes/fn/referral_source_list_edit.php`), with their tests.

## What did it fix?
- Create and Edit Referral Source printed the "already used" refusal as HTML, and it names the other source's name or code: now `output_error(h($error) …)`. The quick edit (textContent) and the API (JSON) hand the plain message on (`test_referral_source_screens_escape_the_refusal`).
- The clash check set only case aside; the utf8mb4_unicode_ci column also sets accents aside and folds İ, so two sources the database reads as one were saved. `pg_referral_source_same()` (`test_referral_source_form_error_compares_as_the_table`).
- Approve Affiliate printed a website with a port (`example.com:8080`, `localhost:3000`) as text, taking the host for a scheme; it is linked over https now (`test_approve_affiliate_form_website_url`).

## What read clean?
- Approve Affiliate: the gates (contacts access, the contact's groups on GET and POST), the GET that only shows, the POST with the session token, the second approval refused in `pg_affiliate_approve()` and by the guarded UPDATE, the notice queued under `edit_contact`, the escaped facts and Summary, the country named from its code.
- Referral sources: the trimmed values, required name and code, the 0–999 sort order, the edit screen's not-found guard and its checked id, Delete with `formnovalidate`, the list quick edit's limits and its JSON refusals.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/approve-affiliate-shared-form.md, docs/memory/ui/referral-source-shared-form.md
