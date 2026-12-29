---
name: mail-notice-links-hunt
description: Bug hunt (2026-12-29) of where the link in every mail and notice leads: how to build a mailed address (language, page name, #part), what was fixed, tried, read clean and left
---

## How is the address of a mailed link built?
- A script of the software directory: `pg_tr_script_url()` / `pg_tr_redirect_script_url($url, $lang)`, which add `pg_lang`; only for the scripts in `pg_tr_visitor_scripts()`.
- A page, in a mail written in the reader's language: `pg_email_confirmation_page_url($path)` or `pg_confirm_address_path($path)`, which add the language's prefix. `PATH . $page_name` alone opens the site's first language.
- A mail designed as a page: `pg_tr_email()` gives its links the prefix, and does not double one that is there.
- A page's name goes through `encode_url_path()`: a mail program ends a link at the first letter outside ASCII.
- The host is `HOSTNAME_SETTING`, the folder `PATH` ([[hostname-in-mail-links]]).

## What was fixed (PR #23431)?
- A signed-out reader of a link with a `#…` part (a comment's `#c-9`) came to the top of the page after the sign-in: the browser never sends that part, so `send_to` had none. `includes/sign_in_fragment.php` adds it in the browser to the form and to the Forgot password and Sign up links.
- The buttons of the payment received, access ending and pre-order opened mails led to the page in the site's first language, although the mail was in the buyer's.
- The same for the membership link of a receipt and of the "membership confirmed" mail.
- `conversations.php?chat=<id>` of a deleted conversation, or of somebody else's, showed an empty pane. It says "This conversation could not be found, or it is not yours to read."
- The comment mails (staff, writer of the form, watchers, a fediverse answer) wrote the page's name unencoded.

## What was tried on a sandbox and is right?
- Real mails in a local catcher: comment to staff, form's owner and watcher, password reset, back in stock, plain-text receipt. An address of 230 characters stands whole in the plain text.
- A private ticket's link at 390 px, signed out: sign-in, a refused password, sign-in, the comment. A password reset in French keeps the language and the return address.
- 30 signed-link scripts with a dead or cut link, in two languages, signed out: each says so in a sentence.
- Panel links to a missing order, return, product, form, comment, booking, quote, invoice, receipt or contact, and to one the reader has no right to: a sentence, no circle. Workspace links to a missing channel, message, thread, note or task too.

## What was left?
- A link to a deleted comment opens its page without a word about the comment.
- `privacy_centre.php?view=requests&request=<gone>` shows the plain list; the webhook notices open `api_settings.php`, not the webhook.
- Not run: an install in a sub-folder or on https with www (read in code, the folder in unit tests); a campaign mail; the tickets mail of an order.

Tests: `tests/sign_in_fragment_test.php`, `tests/mail_page_link_language_test.php`, `tests/chat_link_missing_test.php`, `tests/comment_mail_page_name_test.php`.

Related: docs/memory/ui/notification-links.md, docs/memory/ui/one-notice-five-ways-hunt.md, docs/memory/commerce/mail-link-weeks-later-hunt.md
