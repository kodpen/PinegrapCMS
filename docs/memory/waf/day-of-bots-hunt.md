---
name: day-of-bots-hunt
description: Bug hunt of a day bots pour junk onto a site (#19068) - comment and sign-up limits per address, mail queue lanes, the chat list, Delete Selected of Comments; what read clean, what was left
module: visitor_write_limit, comment_delete
---

## What was walked?
- On a sandbox, by script: about 80 comments, 60 sign-ups, 34 contact form posts, 63 site chats and 62 carts, from one and from many addresses, a real customer among them; then the clean-up in the panel. Default settings, the maths CAPTCHA answered by the script, the firewall off.

## What was fixed?
- A customer's password reset waited behind every junk notice: the mail queue sends 25 a run in plain order. `pg_mail_queue_lanes()` sends kinds `account` and `order` first, then the rest, as the SMS queue does.
- One address could post comments and open accounts without end; each comment rings the staff, each account may mail the address typed. Now `pg_visitor_write_throttled()` holds them.
- Its limits: 10 comments in 10 minutes (`cmt_new`), 20 new accounts an hour (`acc_new`), 40 pasted order lists in 10 minutes (`ord_list`), per `waf_ip_subject()`. Staff and uncounted addresses pass; only an account that was opened counts (every try while accounts are not disclosed, `core/sign-up-by-link.md`); the form comes back with what was typed and says why. Wide on purpose: an office or a mobile operator shares one address.
- "Check visitors against StopForumSpam" promises comments and registrations, but they were asked only through the CAPTCHA. `pg_visitor_write_spam_check()` asks with the CAPTCHA off too.
- The panel chat listed the newest 50, so a waiting customer fell off behind junk while the badge counted them. An open chat the viewer has not read stays listed, up to 500 rows.
- A deleted site chat left its "New site chat message" bell line with the visitor's words. The line carries `pg_chat_bell_mark()` in `notifications.send_to` and goes with the chat; lines written before stay.
- The Comments list had no bulk action. Delete Selected (`delete_comments.php`) deletes what is picked, each with its page's edit right, through `pg_comment_delete()` (`includes/fn/comment_delete.php`). Edit Comment's Delete has the same steps in `edit_comment.php` (held by #19049 then): what one learns to delete, the other needs too.

## What read clean?
- Custom forms: the visitor's limit stops one address at 10 an hour; the refused form keeps what was typed. The site's own address as sender is stored as any other; a mailbox drops its own mail (`ws_mail_loop_reason()`).
- Site chat's limit per address, booking holds (20 in 10 minutes), the same comment sent twice.
- Submitted Forms' Delete Selected takes the bell lines and the unread count.

## What was left?
- #19138: the limit per e-mail address refuses a customer whose address a script typed. #19139: deleted junk leaves contacts, accounts, list members and queued e-mails. #19140: an empty cart counts as left without ordering. Chats are cleared together since #19558 (`ui/chat-select-many.md`).
- Not tried: StopForumSpam's own answer, a real mail server, device push, payments, flows started by junk forms, bookings by script (read in the code).

## Tests?
- `tests/visitor_write_limit_test.php`, `tests/chat_flood_list_test.php`, `tests/comment_delete_selected_test.php`, `tests/mail_queue_test.php`.

Related: docs/memory/waf/form-spam-checks-hunt.md, docs/memory/waf/form-submission-limits.md, docs/memory/workspace/chat-requests-hunt.md
