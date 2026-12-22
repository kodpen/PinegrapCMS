---
name: sign-up-text-lengths
description: The longest e-mail address, username and name the sign-up, membership, e-mail preferences and account-opening custom forms take, and who refuses a longer one
module: auth
---

## How long may a member's own texts be?
- First and last name 50 characters; e-mail address, username and password hint 100: the widths of `user` and `contacts`. Letters, not bytes: 50 Turkish letters fit.

## Who refuses a longer one?
- `pg_member_text_lengths($form, $fields)` (`includes/fn/auth.php`) marks the field with "{var:1} can be at most {var:2} characters long."; what was typed stays in the box and nothing is written. It counts with `pg_name_too_long()` (`ui/name-length-refusal.md`).
- Called by `pg_member_register()` (the classic sign-up screen and the registration widget), `pg_member_activate()` (the membership entrance and its widget) and `email_preferences.php` (a member's address change, and the change mailed for confirmation).
- A custom form that opens an account (`custom_form_pages.auto_registration`): `pg_cf_account_email_field()` holds its e-mail address fields to 100 characters, or to the field's own shorter maximum.
- The names and addresses of the checkout and the profile are not checked here.

## What was the symptom?
- An address of 101 characters opened an account under its first 100 (the session is not strict): the person could not sign in with it and no mail reached them.

## Why do the sign-up boxes have no maxlength?
- A browser cuts a pasted text at `maxlength` without a word, which is the same fault: the address in the box would no longer be the one pasted. The sentence tells the person.

Test: `tests/signup_text_lengths_test.php`.

Related: docs/memory/core/member-registration-hunt.md, docs/memory/ui/name-length-refusal.md
