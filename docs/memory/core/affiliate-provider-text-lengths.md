---
name: affiliate-provider-text-lengths
description: An e-mail address or name longer than its column on the affiliate sign-up form and on a sign-up through Google, Microsoft or Apple: what is refused, what is shortened and why
module: signin
---

## What does the affiliate sign-up form do with a longer text?
- `affiliate_sign_up_form.php` calls `pg_member_text_lengths()` for the first name, last name and e-mail address: the field is refused with the sentence of the other sign-up forms, what was typed stays, nothing is written ([[sign-up-text-lengths]]).
- The form also changes the member's account address ([[affiliate-sign-up-email-change]]), so a cut address moved an existing account to an address that is not the person's.

## What does a sign-up through a provider do with an address over 100 characters?
- `pg_signin_create_member()` opens no account: `pg_signin_new_account_problem()` (pure) gives the sentence and `pg_signin_fail()` shows it on the sign-in screen, before the contact is written. The refusal is in the activity log.
- Only opening an account is refused. An account already connected still signs in, and Connect works: `user_identities.email` holds 255 characters.
- On the membership hand-over the form itself refuses the address (`pg_member_activate()`).

## What was the symptom?
- An address of 101 characters was cut to 100 without an error on both paths (the session is not strict): the account stood under `…example.or`, no mail reached the person and they could not sign in with the address they typed (#18219).

## Why is a provider's name shortened and not refused?
- The person cannot change it on this site's screen, and a shortened name locks nobody out. `pg_signin_names()` cuts each part at 50 letters, the width of `contacts.first_name` and `last_name`, and leaves no space at the cut.

Test: `tests/affiliate_provider_text_lengths_test.php`.

Related: docs/memory/core/sign-up-text-lengths.md, docs/memory/core/social-sign-in.md, docs/memory/commerce/affiliate-sign-up-email-change.md
