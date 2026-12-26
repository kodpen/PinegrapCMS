---
name: campaign-waiting-present-text
description: An automatic campaign e-mail still waiting to go out takes its profile's present text, sender and page; what keeps the old text (changed by hand, profile off or deleted) and why a waiting flow differs
module: campaign_present_text
---

## Which text does a waiting reminder go out with?
- The one its campaign profile has when it is sent, not the one it had at the sign-up or the order: a corrected link or hour reaches the people already waiting. A reminder already sent is not sent again.
- The present text is written into the campaign's own row (`email_campaigns`), so the job, the edit screen, the preview and the web version agree. Before (#19591) the row kept the text of the sign-up for ever.
- It is written by the job for the campaigns it is about to send, by the preview in the panel for the one opened, and when a profile is saved (form, API, import) for up to 200 waiting campaigns within 10 seconds; the job takes the rest.

## What follows the profile and what does not?
- Subject, format, body or page, and purpose follow together or not at all; the sender, reply and BCC addresses always follow.
- The recipient and the due time never follow. An event that moves still moves its reminders (`calendar_event_changed.php`).
- The language of one about an order is the order's (`commerce/order-campaign-mails-language.md`). Any other stays the one the mail was written in, read from the body's `<html lang>`, a `pg_lang` link, a booking mail's built-in subject, or its translated service name; a language no longer served falls back to the site's own.
- Consent, İYS, bounced addresses and the unsubscribe line are checked at sending, under the present purpose.

## Which waiting campaigns keep the text they have?
- One changed by hand: `last_modified_timestamp` differs from `created_timestamp`. The edit screen saves the whole form, so a change of only the time or status counts too.
- One whose profile is off, deleted, or tied to another action or record since; a profile turned into a flow is off.
- One whose page is deleted, or whose booking, order or card is gone.
- One whose profile names a field no record gives back: the parcel fields of `order_shipped` and `order_delivered`, the `subscription_*` fields. Without such a field the text follows.
- One whose page reads the person (its page type is not Standard, or it holds a system widget, a dynamic region or PHP) after an action of the visitor's own request. For booking, review, credit, abandoned cart and "campaign sent" mails the job draws such a page again; a save or a preview does not.

## Where do the person's fields come from at sending?
- Name, dates and the reference code are filled by the send, as before. Booking, review and store credit fields are built again from the record as it is then (`pg_campaign_present_action_data()`); a new action with fields of its own is added there or to `pg_campaign_present_fields_lost()`.

## Why does a waiting flow not do the same?
- A flow run keeps the version it started on (`workspace/workspace-flows-decisions.md`), so its text boxes keep their text; a page it sends is drawn at sending and is the present one.

## What is left?
- After a change of the page alone, the edit screen shows the earlier page until the preview is opened or the job runs, and Send now sends what is stored.
