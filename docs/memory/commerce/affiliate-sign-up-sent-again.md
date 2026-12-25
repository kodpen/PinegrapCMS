---
name: affiliate-sign-up-sent-again
description: An affiliate who sends the affiliate sign-up form again keeps the code (approved, or switched off with commissions), the affiliate name and the company; who is mailed; when it approves by itself
module: widgets_affiliate_sign_up
---

## What happens when an approved affiliate sends the sign-up form again?
- The code stays: `pg_aff_kept_code($posted, $stored, $approved)` (`includes/fn/widgets_affiliate_sign_up.php`) gives the stored code for an approved contact with a code (`pg_aff_code_is_kept()`) and for an empty box, the posted one otherwise; a kept code is not checked again (`affiliate-sign-up-code.md`). `affiliate_sign_up_form.php` writes it whatever is posted; the classic screen and the designed widget (`pg_aff_prefill()`) open with it.
- Symptom fixed: the form opened with an empty code, so an affiliate who changed the address had to type one; a new code replaced the old, and the links already shared, the group offer's key code and every commission (joined by code) were left with no affiliate.
- The second mail: `pg_aff_sign_up_mail($automatic, $was_approved)` gives 'welcome' (automatic approval), 'approval' (the staff request with the approval link) or '' for an affiliate approved before the save. Before, each new send mailed the welcome again, or asked staff to approve an approved affiliate.
- An applicant who waits may still change the code; staff are asked again only when something changed (`affiliate-application-waiting.md`).

## What when the affiliate was switched off and applies again?
- A code that has earned stays too (PR #18823): `pg_aff_code_earned($code)` finds a commission or a recurring commission profile naming it, the fourth argument of `pg_aff_kept_code()` and the third of `pg_aff_code_is_kept()`. Before, the box opened empty, and the new code left the earlier commissions, paid and owed, without a person.
- Automatic approval is for a new applicant (`pg_aff_approves_itself()`): a contact that has a code and is not approved waits for the staff.

## Which name and company does it write?
- The box opens with the contact's affiliate name, its company only when there is none (`pg_aff_name_box()`), on the classic screen and the widget. Before, it opened with the company, so a save to change the phone renamed the affiliate.
- The company follows the posted name, except where the contact already has an affiliate name and a company of another name: that company stays (`pg_aff_company()`).

Related: docs/memory/commerce/affiliate-approval-and-commission-edit.md, docs/memory/designer/affiliate-sign-up-widget.md
