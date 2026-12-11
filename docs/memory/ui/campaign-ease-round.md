---
name: campaign-ease-round
description: Ease round ER7 of New Campaign (add_email_campaign.php, includes/forms/email_campaign_form.php): what stopped the job, the purpose as choice cards in plain words, card names, what is left
---

## What was the job, and what stopped it?
- Job (ease round ER7, `panel-ease-round-rules.md`): send a message to one contact group tomorrow morning. Used on a sandbox at 1440 and 390 px, light and dark, by keyboard (2026-12-11).
- The job could be done, but: the purpose card read "Purpose (as defined by the CAN-SPAM Act)" with "Commercial" / "Transactional", the law's words, and a five-line help under Transactional; who of a group gets the message stood only there.
- The schedule card read "E-Mail Message Delivery Schedule" / "Send at this Date & Time".
- Recipients opened with a full-width blue banner ("Send message to all Subscribers in my selected Contact Groups") that said nothing about Include / Exclude; the extra address sat in a grey box.

## How is the screen laid out now?
- Form column: Content, Recipients (one help line on Include / Exclude, the groups table, "Also send message to the following e-mail address" as a plain field with one help line), Sender. Status column: "When to send" (label "Date and time to send"), "What kind of message is it?". Save bar: Create.
- The purpose is the look's choice cards (Design examples › Choice cards, `.pg-start.pg-start-choice`): "Offers and news" (only contacts who agreed to receive e-mail get it) and "A notice about an order or account" (every contact in the chosen groups gets it), the law's word (Commercial / Transactional) as each card's note, the transactional rule as one help line under them.
- The words come from `pg_email_campaign_purpose_choices()` in `includes/forms/email_campaign_form.php`; read-only (a completed campaign) prints the plain title with the law's word after it.
- `.pg-campaign-purpose` keeps the two cards one under the other at every width: in the 376 px status column two a row broke every word.
- Edit Campaign shares the schedule and purpose cards, so it reads the same.

## What did the round not change?
- Field names, values, ids, defaults (commercial on New Campaign), the save checks and the API. `tests/campaign_ease_round_test.php` pins the set of field names New Campaign posts.
- Shared keys: "Commercial", "Transactional", "Purpose", "Also send message to the following e-mail address" keep their words; the new words have their own keys.

## What is left for a second round?
- On a phone the groups table squeezes the group name into a narrow column (one word a line for a long name); a stacked row would fix it.
- In the content card, Tab from the body kind (Design / Paste HTML / Plain text) goes back to Subject: the body kind comes first in the source (`includes/fn/campaign_content.php`).
- Create stores the campaign paused; a send time typed here waits for Status "Ready to Send" on Edit Campaign. The notice after Create says so; nothing on New Campaign does.
- Edit Campaign's Recipients still shows the blue banner sentence (read-only list).

Related: docs/memory/ui/email-campaign-shared-form.md, docs/memory/ui/email-campaign-create-refusals.md, docs/memory/ui/panel-ease-round-rules.md
