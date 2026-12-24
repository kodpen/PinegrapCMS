---
name: affiliate-sign-up-code
description: Which affiliate codes the sign-up form refuses (past 50 characters, a referral code's shape, taken) and that it is refused while the affiliate program is off
module: widgets_affiliate_sign_up
---

## Which codes does the affiliate sign-up form refuse?
- `affiliate_sign_up_form.php` asks `pg_aff_code_refusal($code)` (`includes/fn/widgets_affiliate_sign_up.php`, tests in `tests/affiliate_sign_up_code_test.php`) after the required check, then that no commission or recurring profile names the code (`pg_aff_code_earned()`) and that it is not another contact's; both answer that the code is in use.
- 'too_long' past 50 characters (counted in characters): the group offer's key code (`key_codes.code`, varchar 50) holds 50. Before, only the box's `maxlength` held it; a designed form without it, or a hand-made post, stored a longer code, the key code was cut, and the affiliate link and the typed code found no offer.
- 'reserved' for a referral code's shape (`pg_referral_code_shaped()`, `R…-` + ten characters): its commissions read as referral rows, left out of the Commissions screen's totals and closed to Edit Commission and `POST /commissions/{id}`.
- An approved affiliate's kept code (`pg_aff_code_is_kept()`, [[affiliate-sign-up-sent-again]]) is not checked for length, shape or owner (#17013): a code stored before these rules, or typed by staff, refused every later send, so the affiliate could never change the address.
- Generated codes (`generate_affiliate_code()`, five characters) never meet either. The contact screen's code box (`pg_contact_form_affiliate_code_refusal()`) still checks only that the code is free.

## What happens while the affiliate program is off?
- `affiliate_sign_up_form.php` answers "The affiliate program is switched off." before the sign-in and the form, as `POST /affiliates/{id}/approve` does (409 `affiliate_program_off`). Before, the form still approved (automatic approval) and mailed the welcome, or mailed the staff an approval request, for a program that pays nothing.
- A designed page with the Affiliate Sign Up Form widget still draws the form; its post meets the same refusal.

Related: docs/memory/commerce/affiliate-sign-up-sent-again.md, docs/memory/commerce/affiliates-commissions-hunt.md
