---
name: import-users-new-account-mail
description: Import Users sends its "New Account" e-mail through pg_user_new_account_mail(), as Create User does: the reader's language, the sign-in address, an unsent one named on the result page
module: user_write
---

## Who words the "New Account" e-mail of an imported user?
- `pg_user_new_account_mail()` (`includes/fn/user_write.php`), the one builder: Create User, the /users API, the accountant's invitation and Import Users (`import_users.php`, "Notify User") call it. The import hands over what its form posted with the row's own e-mail address.
- So the rules are the same: an account that reaches the panel reads the panel's language, anyone else the site's (`reader-language.md`); an invited accountant is sent to the Accountant screen; a start page that lies in the Recycle Bin, or in a private folder the account cannot view, gives no page name.
- Before, the import kept a copy of the text and wrote to every imported customer in the language of the panel.

## What stays with the import?
- Its result page, in the language of the request: "The e-mail could not be sent to these users…" lists the usernames whose e-mail was refused (`sent` of the builder's answer).

Tests: `tests/add_user_set_password_test.php`, `tests/user_screens_checks_test.php`.

Related: docs/memory/core/user-write.md, docs/memory/core/reader-language.md
