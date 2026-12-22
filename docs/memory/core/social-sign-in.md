---
name: social-sign-in
description: Sign in with Google, Microsoft and Apple: the flow, how an account is matched, where the buttons come from, and the failure screen (no more "404" on a refused sign-in)
---

## Where is the code?
- `includes/fn/signin.php` (functions; pure ones tested in `tests/signin_test.php`), root `signin.php` (start and callback), `google_auth.php` (Google's return address, kept so Google Cloud needs no change; it defines `PG_SIGNIN_PROVIDER` and runs `signin.php`).
- Providers are `includes/connect/providers/*.php` with a `signin` block. Google's app and switch are `config.oauth_google_*` (the app typed on Google's page of Connections); the others are `config.signin_providers` + `connect_apps`. Table `user_identities` (10.74, Google moved in 10.75).

## How is an account matched?
- By the identity (`user_identities`), else by the verified e-mail of an account that has no identity at that provider yet (it is tied then), else an account is opened where the screen allows it (`create` on registration, `membership` hands over to the membership form, `none` on every login screen). On that membership hand-over the password is optional: `pg_member_activate()` skips it, and neither the widget nor the legacy screen's system layout (`get_membership_entrance.php`) marks it `required`; before #6094 the system layout did, so the browser refused the Google sign-up without a password.
- An e-mail the provider does not vouch for never matches. An account whose address matches but is tied to another person at the provider is neither taken over nor opened a second time.
- Only the very address (letter case aside) ties; a look-alike is refused: [[social-sign-in-address-match]].
- A tie by address reads `user_email_verified_at`: a member account whose address was not proven before loses its password, pending link and other sessions and signs in with the provider from then on; staff keep everything; both are stamped as proven: [[account-email-proven]].
- An account opened by the sign-in (`pg_signin_create_member()`) sends the operator's notice to the Registration e-mail address (Settings › Security) once it is signed in, through `pg_member_registration_notice()`, the sign-up form's own; before #13210 such accounts were never announced there.
- That notice when the role must have two-step sign-in: `pg_signin_opened_mark()` keeps the new account in the session and `pg_signin_opened_notice()` sends the notice from `signin.php`, `mfa.php` or `device_limit.php`, whichever signs it in; before, an account that owed the second step was never announced.
- A provider account whose address differs from the account's is tied by connecting it while signed in ("Connect with ...", [[social-sign-in-connect]]); signing in with it before that is refused.

## Does the Blocked Email Addresses list stop a provider sign-in?
- For members, a sign-in that would open or hand over an account, and every Connect: yes, on the address the provider reported and (not for a Connect) on the stored address of the account reached, before anything is tied (#13210). Staff (role below 3) are let through, as with the password (`validate_login()`) and the passkey: `signin.php` asks `pg_signin_reached_role()` (identity holder, else `pg_signin_address_user()`, nothing tied) and `pg_signin_block_refuses()` decides.
- Before (#4005): staff were refused too ("cannot be used on this site"), so an operator whose own address or domain was on the list was locked out of provider sign-in, and one without a password had only Forgot Password.

## What does a refused or failed sign-in show?
- Its own screen, never the site's error page: [[social-sign-in-failure-screen]].

## Where do the buttons come from?
- `pg_signin_buttons()` and which providers show: social-sign-in-buttons.md.

Related: docs/memory/core/social-sign-in-providers.md (adding a provider), docs/memory/core/social-sign-in-buttons.md
