---
name: bug-hunt-areas-agent-reach-mail-reports
description: Bug hunt of Pinegrap AI's reading tools list_mail, read_mail_conversation and read_report (agent-reach AR1, AR2), PR #14830: three faults fixed, what was read clean
---

## What did the hunt fix? (PR #14830)
- read_mail_conversation: the mails' budget counted their text only, so a long conversation of short mails (addresses, subject, JSON escapes) passed the tool answer's 12,000-character cut and lost its newest mails, written last. `ws_mail_ai_mails_fit()` now counts each mail whole as JSON (`ws_mail_ai_mail_size()`); `WS_MAIL_AI_TEXT_BUDGET` (9,000) is that size. A mail is not cut under 200 characters; past that the older ones are left out and counted.
- read_report: the answer named the period asked, not the days the route read. `ws_report_ai_period_read()`: delivery reads the month of the last day or the twelve months ending with it, not_found from the first day up to now, aging the position on the last day.
- read_report seo_issues sent no limit, so the route's 50 findings passed the 12,000 characters and were cut mid-row with has_more lost; it reads 20.

## What was read and found clean?
- Rights: a conversation only through `ws_mail_ai_channel_reached()` (asker, closed channel, model assistant's channels, a box's room), the same check on list and read; the report's scope narrowed to the asker (`api_effective_scopes()`), cash flow by the asker's cash right, a closed request channel refused.
- Outside text: mail words, names and file names only inside the tool answer's data block; `<<<` cannot close it.
- Limits: list 1 to 30, 10 by default; status, box and words through the E-mails list's own validation; periods never past today; each report's query parameters match the route's schema.
- Errors: a route's refusal in the API's own words, a thrown fault as "could not be read".
- PHP 7.1: no newer syntax; `finally` and `catch (Error)` are 7.0.

## What was left?
- list_mail and the API list do not pass the plain boxes (`ws_mail_plain_box_ids()`) as the E-mails screen does, so a plain box's stale status column filters them; left as it matches the API route.
