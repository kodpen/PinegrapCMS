---
name: api-users-create-invitation
description: POST /users answers invitation_sent beside the user's fields: whether the mail server took the New Account e-mail; why the account and the 201 stay when it was refused, and what the caller does then
---

## How does POST /users say that the invitation e-mail was refused?
- The 201 answer is the `User` object with one more field, `invitation_sent` (boolean): `api_user_created_present()` in `includes/api/resources/users.php` reads `sent` of `pg_user_new_account_mail()`, the answer Create User builds its notice from. Until then the refusal was in the Site Log only (issue #18251).
- The e-mail goes at once, not through the queue, so true means that the mail server took it, not that it arrived.
- The declared object is `UserCreated` (`api_user_created_schema()`); `GET /users`, the update and the `user.created` event do not carry the field.

## Why is a refused e-mail not an error?
- The account is open: an error would make an HR or SSO system send the create again and meet 409 `username_taken`. An older client that does not read the field works as before.
- A repeat with the same Idempotency-Key gets the first answer, `invitation_sent` included, and sends no second e-mail.

## What does the caller do on false?
- The set password link is never in the answer (it works for whoever reads it). Once the mail server works, "Forgot password" on the sign-in page or "Reset Password & Send Link" on the user's screen sends a new one.

Tests: `tests/api_users_test.php`.

Related: docs/memory/api/api-users-write.md, docs/memory/core/user-write.md, docs/memory/core/admin-new-account-email-link.md
