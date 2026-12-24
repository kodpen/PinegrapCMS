---
name: settings-password-hint
description: What the Password hint switch of Accounts and sign-in says and does: only staff can read a hint, on Edit User; off on a new site; turning it off deletes no hint
---

## Who can read a password hint?
- Only staff, on Edit User. Its owner is never shown it again: Forgot password stopped showing it (#4044). The switch's sentence says so; the old one, "People may store a hint with their password.", promised a help that is not there (#19637).

## What does a new site start with?
- Off, whatever its starter or language (`platform/install-secure-settings.md`). A running site and a restored backup keep their own value.

## What does turning it off do to the stored hints?
- Nothing: the save writes `config.password_hint` alone, the field is no longer drawn, and Edit User leaves a stored hint as it is while the field is not drawn. A password set from a mailed link clears the old hint; Change Password without the field keeps it.

Tests: `tests/settings_security_fold_test.php`, `tests/install_secure_settings_test.php`.
