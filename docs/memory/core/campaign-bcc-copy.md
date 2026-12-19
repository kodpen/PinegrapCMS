---
name: campaign-bcc-copy
description: A campaign e-mail's BCC (campaign BCC field, flow e-mail box Sender BCC) gets its own message: no personal unsubscribe link, no web version link, no List-Unsubscribe headers
module: mail
---

## What does the BCC address of a campaign mail get?
- Architect (2026-12-19, agent channel note 39): the BCC copy carries no personal unsubscribe link and no List-Unsubscribe headers, in flows and in campaigns alike. Before, pressing Unsubscribe (or a mail client's one-click unsubscribe) in the BCC inbox unsubscribed the customer.
- Since #16907: `email()` splits every `type` `campaign` mail with a `bcc` (`pg_mail_campaign_bcc_split()`): the customer's message goes without the BCC and is otherwise unchanged; then the copy goes to the BCC address as a message of its own.

## Why its own message?
- Over SMTP a BCC is only an envelope recipient: it gets the very body and headers the customer gets. Taking the link out for one reader needs a second message.

## What is different in the copy?
- Body (`pg_mail_campaign_bcc_body()`): a link (`<a>`) whose address holds the customer's preferences link (`email_preferences.php?id=<their id>`) or the web version of their recipient row (`view_email_campaign.php?r=<reference code>`) keeps only its words ("Update email preferences", "unsubscribe", "View this email at our site"), so the footer reads as the customer sees it.
- Such an address written out as text (plain text footers, a flow's HTML footer) becomes "[the recipient's own link, left out of this copy]".
- No `purpose`, so `email()` adds no List-Unsubscribe / List-Unsubscribe-Post; no `bounce_ref` (a bounce of the copy is not recorded against the campaign or the customer); `notify_sender` false; no Cc; `to_name` empty.
- The personal marks come from `pg_mail_campaign_personal_marks($to, $reference_code)`; the campaign properties carry `reference_code` (`pg_email_campaign_mail_properties()`, from the job's recipient row and from Send now).

## When is the copy sent?
- Only after the customer's message went: a refused delivery that the job or the queue retries does not copy the BCC again. The copy's failure is not the campaign's: `pg_mail_last_error()`, `pg_mail_last_sent_mime()` and the rest are set back to the customer's.
- A queued mail (`'queue' => true`, a flow box) is split when the queue sends it.

## Does the copy count or track?
- No: it has no `email_recipients` row, so it is not in the campaign's sent count, recipients or progress. There is no open pixel; the only per-customer links are the two above, both taken out. The `?t=` codes on links to the site (`pg_mail_page_tracking_codes()`) are campaign-wide, not per customer, and stay.

## What did not change?
- A mail of another type (`system`, an order receipt, a form's admin mail, a flow box sending information mail) keeps its BCC in the same message: it carries no personal unsubscribe link.
- A flow e-mail box to a contact group still refuses a BCC (`ws_flow_mail_group_bcc_problem()`, `workspace/workspace-flows-email-group-canvas.md`).
- Tests: `tests/mail_campaign_bcc_copy_test.php`.
