---
name: form-account-shared-device
description: On a device several people use each form's entry belongs to the person who sent it: auto-registration in kiosk mode and outside it, the session's note, the address compared
module: form_account
---

## Whose is a form's entry on a device several people use?
- Each form's entry belongs to the person who sent it (#20185). The functions are in `includes/fn/form_account.php`, the tests in `tests/form_account_test.php`.

## What does auto-registration do in kiosk mode?
- A form's and the checkout's open the account and mail its set password link; the browser stays signed out. The entry or the order belongs to the new account. An address that has an account already gets no sign-in, as everywhere.
- The link goes with the sender's copy or the receipt; when that did not carry it (switched off, a layout without it, a fee still owed), `pg_form_account_kiosk_mail()` sends an e-mail of its own.
- No page draws the link there: the confirmation page, the receipt and the form's message say "The link to set your password is in the e-mail we sent you." (`pg_form_account_no_link_text()`). The first page that says it takes the note out of the session (`pg_form_account_note(…, true)`).
- While e-mails are drawn (`pg_cf_new_account_mailing()`, every copy) the note stays and the link is given.
- A next page only for those who signed in is not opened in kiosk mode: the form shows its message (`pg_form_account_page_shut($page_id, $form_page_id)`), in `custom_form.php`, the paid form's return, the classic form and the Custom Form widget.

## And outside a kiosk?
- The form signs the visitor in without a sign-in cookie, for as long as the session lives, and leaves a note, `$_SESSION['software']['form_account_user']` (`pg_form_account_mark()`); `pg_form_account_opened_session()` is the one function that answers "only a form opened this session".
- `pg_session_sign_in()` takes the note away, so every sign-in with a proof does: password, provider, passkey, the set password link. A first password chosen on the change password screen is no proof and keeps it.
- A form sent with another address than the account's ends such a session first (`pg_form_account_leave()`): a sign-out with its cart, then a new visitor's entry. The same address, or no address, changes nothing. A session with a password is never ended by a form.
- The checkout is not part of this: a member may pay with another billing address.

## Which address is compared?
- The one the form takes from a visitor who is not signed in: the field connected to the contact's e-mail address, else the only e-mail field (`pg_form_account_typed_address()`), trimmed, without case, and only when it is a valid address.

## Why is it asked in init.php?
- The user of a request is kept in constants from `initialize_user()` on, so the session has to be settled before it. `custom_form.php` defines `PG_CUSTOM_FORM_ENTRY`; the form's token is checked first. `pg_form_account_carried()` names what goes into the new session: the token, the question of the posted spam check and the kiosk mark. Without the question the second sender's right answer was refused as wrong (#23159).

## Where is the owner told about kiosk mode?
- One sentence under "Enable Auto-Registration" on Edit Page and under "Open an account for a visitor who has none" in the visual designer.

## What when the site does not say whether an address has an account?
- `account-opening-one-answer.md`: every form answers nearly as in kiosk mode, with one sentence for every address.

Related: docs/memory/platform/kiosk-mode.md, docs/memory/core/auto-registration-set-password-link.md, docs/memory/commerce/order-completion-account.md, docs/memory/core/session-token-binding.md
