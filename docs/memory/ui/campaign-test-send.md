---
name: campaign-test-send
description: "Send a test to me" on Edit Campaign (MA5e): to oneself and five more, the stored body after a save, never counted, ten tests an hour per user, the sample photo warning
module: campaign_test_send
---

## Where is it, and what does it send?
- On Edit Campaign's content card, at the end of its side, while a manual campaign can still be saved (not a sent one, not an automatic one): "Test e-mail" with a field for up to five more addresses, a line saying where it goes, and the button "Send a test" (`pg_campaign_content_card()`, option `test`; the step's name stays "Send a test to me").
- The button posts the form: the addresses are checked first (`pg_campaign_test_addresses()`, pure: one's own first, each once, split on commas, semicolons and spaces), then the campaign is saved as Save does, then the stored body is sent and the screen stays open with a notice naming the addresses in brackets, so it reads for one and for several (architect, channel 3484).
- Return in "Test e-mail" presses "Send a test" (a small script in the test part); Return in any other field saves, through the hidden, nameless first submit button of the edit form (`ui/return-key-default-button.md`). Before #13849 Return anywhere in the form pressed the card's first button: "Send a test", or "Take the design again" when the page had changed.
- A wrong address, six more addresses, or no address at all (a user without one and nothing typed) stops with the error and saves nothing.

## How is it sent, and what is it never?
- `pg_campaign_test_send()` (`includes/fn/campaign_test_send.php`): subject "[Test] …", marked once (a subject already starting with the mark keeps it alone), through `email()` with `pg_email_campaign_mail_properties()`, type campaign, so the campaign mail server is the one tried.
- Merge fields (`pg_campaign_test_merge()`, pure): the user's contact (`user.user_contact`) filled as the campaign send fills them (`pg_mail_merge_contact_fields()`, ^^name^^ with salutation and suffix, or the nickname); Jane Doe only when the contact gives no name at all, or there is none. Before #13409 ^^name^^ lacked salutation and suffix, and a nickname-only contact got Jane Doe for first and last name.
- Body per address (`pg_campaign_test_body()`, pure): a commercial plain text test ends with the organization line and the preferences link of the address it goes to, as `email_campaign_job.php` ends it (missing before #13409).
- Never counted: no `email_recipients` row, no reference code, no bounce reference (the campaign is passed without its id), no BCC, no `t=` code on a link to this site (#18817: a visit from a test counted as the campaign's; a plain text body is sent as typed); the web version and preferences links lead nowhere in a test.
- A refused send is a warning naming the address and SMTP Settings; the activity line is written only when at least one address got the test (before #13409 also when every address was refused).

## What is the limit?
- Ten presses an hour per user (`pg_campaign_test_hourly_limit()`), each press one whatever the number of addresses: a `waf_rate` bucket `campaign_test|<user id>`, failing open without the firewall's tables. Over it, the campaign is still saved and the warning says so.

## What is the sample photo warning?
- While the stored HTML body holds a ready design's stand-in picture (`picsum.photos`, `placehold.co`, `pg_campaign_test_sample_photos()`, pure), an amber line asks for one's own pictures, with the design above the card's line (under "Edit the design" and its hint), not in the test part (architect, channel 3484); the send is not stopped.

Test: `tests/campaign_test_send_test.php`.

Related: docs/memory/ui/campaign-content-step.md, docs/memory/core/email-campaign-send.md
