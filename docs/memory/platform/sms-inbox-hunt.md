---
name: sms-inbox-hunt
description: The bug hunt in customers' SMS and SMS answers (2026-12-17): the inbox, the Twilio webhook, stop words, the answer and its queue row; what was fixed, read clean and left
module: sms_inbox
---

## Which area was it?
- A customer's SMS and the answer to it: `includes/fn/sms_inbox.php`, `sms_reply.php`, `sms_messages.php`, `sms_webhook.php`, the inbox parsers of `includes/sms/netgsm.php` and `iletimerkezi.php`, the SMS branches of `includes/workspace/mail_phone.php` and the drawer's counter in `workspace_mail.js`.
