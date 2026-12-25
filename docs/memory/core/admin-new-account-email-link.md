---
name: admin-new-account-email-link
description: Account e-mails an administrator triggers (add, import, reset) carry a set password link, never a password; with Notify User off the Create User notice shows the link
---

## What did the e-mails carry before?
- `add_user.php` and `import_users.php` ("Notify User") mailed the random password; `add_user.php` repeated it in the panel notice.
- `reset_password.php` ("Reset & Send Password") mailed a new 10-letter password without `'secret'`, so a failed send wrote it to the Site Log (`log`, readable by managers) and the delivery-failed notice; the panel notice showed it and said "e-mailed" without checking the send (#4064).

## What do they carry now?
- New account: `pg_new_user_email_body()` writes the address, the link (or the "Forgot password" sentence without `ENCRYPTION_KEY`) and the Login lines; sent `'secret' => true`.
- No screen prints an account's password; `pg_user_create()` returns only `'id'` (owner 2026-12-01, `workflow/decisions-made-product-134.md`).
- "Notify User" off: `add_user.php` issues the link all the same; `pg_new_user_notice($notified, $sent, $url)` says "…Pass this link on to set a password; it works once, for 24 hours." and `pg_new_user_notice_link_box($url)` adds the link in a read-only box with `pg_copy_button()`. Without `ENCRYPTION_KEY` the notice points at "Forgot password". The link is written nowhere else (no Site Log, activity line or redirect address); it rides the liveform session to View Users.
- No link and no "Forgot password" either (no set password page, or no e-mail set up): `pg_set_password_no_way_in_html()` says so in one warning, with a link to the Encryption key card, on Create User, Reset Password, Import Users and the accountant's invitation.
- "Notify User" on and the e-mail refused: the warning says so and shows the same box, since "Forgot password" goes through the same mail server.
- Reset (#4093): the old password is replaced by a 32-letter random one nobody is told (it only locks the old one out), remembered sessions are revoked, then `pg_set_password_link_issue()` / `pg_set_password_link()` issue the link. `pg_reset_password_email_body()` builds the same shape of body; sent `'secret' => true`.
- The reset e-mail is in the panel's language for an account that reaches the panel, else in the site's, as "New Account" is (#19306).
- The notice is `pg_reset_password_notice($url, $sent)`: link sent, sent without a link ("Forgot password"), or the send failed. The button and its confirmation read "Reset Password & Send Link".
- Who may reset whom is unchanged: manager gate, CSRF token, not one's own account, a non-administrator only below their own role.
- The link is the same single-use HMAC link a form's auto-registration issues: `core/auto-registration-set-password-link.md`.

## Where are the tests?
- `tests/add_user_set_password_test.php`, `tests/user_reset_password_link_test.php`.
