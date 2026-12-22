---
name: social-sign-in-disconnect
description: When the designed Account Security part offers Disconnect Google, Microsoft or Apple: three flags a provider, and how a Google block saved with the older conditions is read
module: widgets_account
---

## When does the designed part offer Disconnect?
- The widget `account_security` has three flags a provider: `has_<p>` (connected), `<p>_removable` (another way to sign in remains) and `<p>_only` (the only way in), for Google, Microsoft and Apple alike (`pg_sw_account_signin_flags()`).
- Removable is `pg_signin_can_remove()`, the rule `account_security.php` refuses by: a password, or another connected provider that is on. It counts no passkey.
- `has_password` / `password_not_set` ask only for a password; other parts use them.

## Why did an account with Google and Microsoft get no Disconnect Google?
- The shipped tree had the Google form under `has_password` and its note under `password_not_set`, so an account without a password was told to set one first, while the system screen offered the button (#17557). The tree now uses `google_removable` / `google_only`.

## What happens to a part saved before that?
- `pg_sw_fit_google_disconnect()` reads the shipped arrangement with the new pair each time the part is drawn; the stored tree is not written, and the Options panel still shows the old conditions.
- The arrangement: a block under `has_google` whose own children hold one form under `has_password` with `unlink_google` as its only action, and one note under `password_not_set`, nothing else in the block under either condition. Restyled or reworded, it still counts.
- Any other arrangement is its designer's and draws as it did. No case offers a Disconnect the server would refuse because of the new pair: both read the same rule.

Related: docs/memory/core/social-sign-in-connect.md, docs/memory/designer/account-widget-forms.md
