---
name: mail-transport-webhook-mapping
description: How each mail transport's webhook reader (Postmark, Mailgun, Brevo, Resend, SES) maps a provider event to hard, soft, complaint, delivered or nothing, and which reports place no bounce
module: mail_webhook
---

## Postmark?
- Bounce `HardBounce`/`BadEmailAddress`/`ManuallyDeactivated` hard, `SoftBounce`/`Transient`/`DnsError`/`InboxFull` soft; SpamComplaint; Delivery. Other bounce types (AutoResponder, Blocked, …) are nothing.

## Mailgun?
- `failed` permanent is hard, but reason `old` (retries given up after hours) soft. Temporary is one retried attempt and nothing (before, each attempt counted, so one deferred message stopped the address; #13332).
- Reason `suppress-unsubscribe` (Mailgun keeps back a message to an address on its own unsubscribe list) is nothing: before #13910 it was a hard bounce, and the person's order mail stopped with it. `suppress-bounce` and `suppress-complaint` stay hard.
- `complained`; `delivered`.

## Brevo?
- `hard_bounce`/`invalid_email` hard, `soft_bounce` soft, `spam` complaint, `delivered`. A batched webhook posts a JSON list of these; each is read (before, the list answered 400 and every report was lost; #13332).

## Resend?
- `email.bounced` Permanent hard, else soft; `email.complained`; `email.delivered`; one event per `to`.
- `to` comes back as sent: `"Name" <address>` for a recipient with a name (`pg_mail_resend_list()`); the address inside is read (#13910; before, such a report recorded nothing).
- The report names the message, not the recipient: with more than one `to` a bounce or complaint is nothing, a delivery still counts (#13910; before, every `to` was suppressed). A bounce of a cc or bcc copy cannot be told apart from the `to` (the report lists only `to`); left as it is.

## SES?
- Bounce Permanent hard, Transient/Undetermined soft; Complaint, but `complaintFeedbackType` `not-spam` is nothing (it takes back a spam mark; #13332); Delivery (`notificationType` or `eventType`).
- A subscription with SNS "raw message delivery" posts the SES notification without the envelope; with header `x-amz-sns-message-type: Notification` it is read as the Message, the id from `x-amz-sns-message-id` (#13910; before, each such report answered 400 and was lost).

Related: mail-transport-webhooks.md, mail-bounces.md
