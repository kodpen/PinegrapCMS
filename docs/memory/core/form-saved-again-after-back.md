---
name: form-saved-again-after-back
description: Sent again after Back, a submitted form, invoice, quote, delivery note or comment is stored once; how a comment is recognised without a key, what counts as a change, how to drive it
module: form_saved_once
---

## Which screens were still saving twice, and what happens now?
- Before (issues #18145, #18146): Back after a save and the button once more made a second record on Add Submitted Form, the invoice, quote and delivery note screens, and a second comment with a second approval e-mail.
- The four screens carry the key of `includes/fn/form_saved_once.php` (`pressed-twice-hunt.md` has the three calls) and are in the list of `tests/form_saved_once_test.php`. The invoice screen remembers both ends: the draft and the issued invoice.

## What does the key count as a change?
- Any changed value saves a second record; so does another button: a draft saved, Back, then Issue.
- A file chosen anew is a change (`pg_form_saved_once_files()`, a hash per file). A file missing now is not: Back can empty the file fields.

## How is a comment recognised?
- Comment forms carry no key. `pg_comment_sent_already()` compares the text with the comments this session sent (`$_SESSION['software']['added_comments']`) to the same page and item.
- The same comment: same text, account (a visitor: the typed name), stars, parent, kind and file. Another page, item, parent, star value or file is another comment.
- One deleted or edited since is not found, so its text can be sent again.

## Why does the check in `add_comment.php` sit before the CAPTCHA?
- The first sending used the question up and made a purchase "reviewed": later, the visitor would read one of those refusals instead of "This comment was sent already, so it was not added again."
- It is added with `add_error()`: the classic comment form prints errors and no notices.

## How is it driven in a browser?
- Panel pages are sent `no-store` and the ERP forms have `autocomplete="off"`: headless Chromium brings the ERP forms back empty on Back. Send the first save's body again to reach the second save.
- An approval e-mail the sandbox cannot send leaves a line in `log`: count those, `mail_outbox` stays empty.
