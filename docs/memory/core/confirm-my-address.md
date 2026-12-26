---
name: confirm-my-address
description: The "Confirm my address" button of My Account and the link in a new account's welcome mail: which way the link goes, where the button stands, who never sees it
module: confirm_address
---

## What does "Confirm my address" do?
- Owner (2026-12-25): a button in My Account, and one link with two outcomes. An account speaks for an address only once the address is proven ([[account-speaks-for-proven-address]]), and an ordinary sign-up had no way to prove its own.
- It mails a link to the address stored on the account, never to one typed, under the limits of "Forgot password" (`pg_password_reset_guard()`). The screen says the same whether or not a mail went.
- The link is the reset link (`user.token`, 24 hours, ended by a changed address or password). It replaces a link sent earlier.

## Which way does the link go?
- `pg_confirm_address_open()` asks before either set password screen draws its form (`get_set_password.php`, the set password widget).
- Opened in the session that asked, by the account it was asked for: the address is stamped (`pg_user_email_verified_stamp()`), the link is spent, the password, passkeys, second step, providers and other sessions stay, and My Account shows "Your e-mail address is now confirmed." The same link pressed again there lands on My Account too.
- Opened anywhere else, another account included: the "Forgot password" way, a new password and what it removes ([[account-email-proven-reset-link]]). Opening it writes nothing.
- The session keeps a hash of the token, never the token: `$_SESSION['software']['confirm_address']`. A sign-out, another sign-in, a newer request, a changed address and an expired link end it.
- The mail says both outcomes, a sentence each (`pg_confirm_address_outcomes()`; staff keep their passkeys and providers), in the language of `pg_outside_mail_account_lang()`, and is `secret`.

## Where does the button stand?
- `pg_confirm_address_block()`; the post is `confirm_address` in `account_security.php`, the answer is read at the button.
- My Account: the widget puts it after the element that shows `email_address` (`pg_confirm_address_place()`), on an account page only, not in a greeting of a header; the classic templates print `$confirm_address`, a saved layout without it gets it on top; the built-in screen too.
- Under the sentence over the support requests, in a page opened into elements as well.
- `privacy_request.php`, the form and the page after the send. Confirming the address does not send a request that already waits for its own link.
- E-mail Preferences, above the boxes that wait for it ([[email-answers-unproven]]).
- Not in My Account Profile.
- On a classic page its class is `software_input_submit_small_secondary`: the shipped themes draw `…_tiny_secondary` as a 16 px square for an icon.

## Who never sees it?
- `pg_confirm_address_account()`: a proven account, one counted at the upgrade (1), a site without the column, and an operator signed in as the member.

## And the welcome mail?
- The Account E-mail widget offers `__confirm_address_url` and the flag `can_confirm_address` (welcome only); the widget's starter layout shows both. `pg_account_email_send_welcome()` stores a link and marks the mail secret only when the page carries it; a page without it goes out as before, and the designer says so and offers to add it ([[welcome-page-confirm-link]]).
- Only while the new account is signed in in this session: a sign-up through the API carries no link, a provider sign-up is proven already. Create User and Import Users prove nothing.
- The shipped design templates' welcome pages show it under their sign-in button ([[design-template-all-templates-rules]]); a site installed before keeps its own page.

## Tests?
- `tests/confirm_address_test.php`.

Related: [[account-email-proven]], docs/memory/workspace/support-requests-address-not-proven.md, docs/memory/designer/account-email-pages.md
