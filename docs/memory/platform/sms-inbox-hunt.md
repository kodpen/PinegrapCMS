---
name: sms-inbox-hunt
description: The bug hunt in customers' SMS and SMS answers (2026-12-17): the inbox, the Twilio webhook, stop words, the answer and its queue row; what was fixed, read clean and left
module: sms_inbox
---

## Which area was it?
- A customer's SMS and the answer to it: `includes/fn/sms_inbox.php`, `sms_reply.php`, `sms_messages.php`, `sms_webhook.php`, the inbox parsers of `includes/sms/netgsm.php` and `iletimerkezi.php`, the SMS branches of `includes/workspace/mail_phone.php` and the drawer's counter in `workspace_mail.js`.

## What was fixed?
- A stop word with a comma, quotes or brackets around it, a byte-order mark or zero-width space, or the combining dot of a lowercased "İ" was read as a question: no refusal was written (`sms-incoming-stop-words.md`).
- Twilio's `OptOutType` STOP (Advanced Opt-Out with the account's own keyword) is now a stop, as İleti Merkezi's UNSUBSCRIBE.
- An SMS or WhatsApp answer deleted from Communication › Sends before it left read "Waiting to be sent" for good, without Send again (`workspace/mail-sms-reply.md`).

## What was read and found clean?
- Twilio's signature (configured address, sorted fields, auth token, `hash_equals`), the 405/429/404/403/413/401 ladder, the empty TwiML answer.
- Duplicates: the item hash per transport, the unique key for a delivery read twice, no refusal for a duplicate, `pg_sms_stop_due()` for polled messages read again.
- Number matching: `pg_sms_number()` and its variants for Netgsm's, İleti Merkezi's and Twilio's senders; the conversation by E.164 digits; the first contact by mobile.
- The 7 days from `last_in_at` (never moved back), the reply target and resend, `pg_sms_parts()` and its JS twin on GSM-7, the extension table, UCS-2 and emoji.
- The texts of `sms_inbox.php`, `sms_reply.php` and `sms_messages.php` go through `lang()`.

## What was left?
- A stop sent to a polled provider's number while no SMS channel takes messages is not read: the job asks the inbox only for an enabled SMS box (as built, WA16b).
- The drawer's textarea caps at 1000 UTF-16 units while the counter and the server count characters: an emoji-heavy answer stops before "1000 / 1000". Harmless.
