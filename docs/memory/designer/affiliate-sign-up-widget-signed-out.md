---
name: affiliate-sign-up-widget-signed-out
description: The Affiliate Sign Up Form widget for a visitor who is not signed in: sign in first and come back, the starter's signed-out part, old trees fitted per request, its settings (#14132)
module: widgets_affiliate_sign_up
---

## What does a visitor who is not signed in see?
- No form: the heading, the signed-out message and a sign-in link that brings them back to this page (`?send_to=` the request's address without its own `send_to`, `pg_acct_login_url_send_to()`), drawn by `_pg_acct_render_signed_out()` as the account widgets do; not in `edit` mode. A page of the classic type does the same in `get_page.php`.
- A post whose sign-in ended meanwhile (the form was drawn signed in) goes to sign in and back to the page it was posted from (`pg_aff_sign_in_send_to()`, the posted `current_page_id`'s page, else the request), not to the classic screen (#17013). What was typed is not kept.
- Before, the whole form was drawn blank; Sign Up sent the visitor to sign in and then to `affiliate_sign_up_form.php`'s classic screen, and everything typed was lost.
- Starter: the form sits in a group bound `is_signed_in`, then `_swAcctSignedOut()` (`is_signed_out`). A tree designed before has no signed-out part: `pg_aff_fit_signed_out()` gives it one per request (the submit button's siblings after the leading headings go into an `is_signed_in` group), never saved.
- Settings: Sign-in page (`login_page_id`, Automatic: a login widget page, else the classic sign-in page) and Signed-out message (`not_logged_in_message`); tokens `__login_url`, `__not_logged_in`.

Related: docs/memory/designer/affiliate-sign-up-widget.md, docs/memory/designer/account-widget-forms.md
