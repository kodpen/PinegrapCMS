---
name: affiliate-sign-up-sent-again
description: An approved affiliate who sends the affiliate sign-up form again keeps its code and gets no second welcome; staff get no approval request for it
module: widgets_affiliate_sign_up
---

## What happens when an approved affiliate sends the sign-up form again?
- The code stays: `pg_aff_kept_code($posted, $stored, $approved)` (`includes/fn/widgets_affiliate_sign_up.php`) gives the stored code for an approved contact with a code (`pg_aff_code_is_kept()`), the posted one otherwise; a kept code is not checked again (`affiliate-sign-up-code.md`). `affiliate_sign_up_form.php` writes it whatever is posted; the classic screen and the designed widget (`pg_aff_prefill()`) open with it.
- Symptom fixed: the form opened with an empty code, so an affiliate who changed the address had to type one; a new code replaced the old, and the links already shared, the group offer's key code and every commission (joined by code) were left with no affiliate.
- The second mail: `pg_aff_sign_up_mail($automatic, $was_approved)` gives 'welcome' (automatic approval), 'approval' (the staff request with the approval link) or '' for an affiliate approved before the save. Before, each new send mailed the welcome again, or asked staff to approve an approved affiliate.
- A pending applicant may still change the code and is asked about again.

Related: docs/memory/commerce/affiliate-approval-and-commission-edit.md, docs/memory/designer/affiliate-sign-up-widget.md
