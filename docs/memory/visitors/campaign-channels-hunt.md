---
name: campaign-channels-hunt
description: Bug hunt of one campaign on several channels (2026-12-23, #19052): visits of two campaigns merged, link checkers counted, short links losing the e-mail's code; why two figures differ, what was left
module: seo, short_link_redirects, lead_touch
---

## What was walked?
- On a sandbox by requests: a landing page through short links (page with a tracking code, 302, address with utm tags), two browsers behind one address, a second door in one session, bots, a HEAD request; visits over midnight on a site clock (Asia/Tokyo) that is not the server's, from the rows and from the daily summary.
- Read only: the e-mail and SMS audiences and send checks, push, the journey, the reports and `read_report`. Nothing was sent.

## What was fixed (#19052)?
- Two people behind one address who came by links with different utm tags became one visit, and the second one's campaign replaced the first's (`visitor-counter-dedup-key.md`).
- A HEAD request (link checkers, often under a browser's name) was counted as a visit and a page view: `pg_request_is_head()`.
- A short link to an address of this site dropped the `t=` code a campaign e-mail writes on it: `pg_short_link_carried_query()` takes it along; another site is told nothing.
- That link's 301 carried no cache rule, so browsers kept the old target after a correction: now `Cache-Control: no-cache`. A 301 chosen under "How it answers" is left as a permanent move.
- Lead sources listed "OpenDay" and "openday" apart, Visitors as one.
- The Conversions tile "Forms submitted" counts visits, a Visits goal "Only for" a page counts page views: both now say so.
- Tests: `tests/campaign_channels_hunt_test.php`.

## Why may two figures differ, with reason?
- Form entries (Submitted Forms, dashboard) and visits with a form (Visitors, API, assistant): one visit counts once, on the day it began.
- A permanent short link's opens are not counted; `use_count` is for timed and one-time links. A QR code is its short link's address, so scans are that link's visits; a poster needs a link of its own.
- Journey and Lead sources hold only visitors who accepted marketing cookies.

## What held?
- Bots under their own name open no visit. Summary and rows agree per day, campaign and channel.
- By reading: an e-mail opt-out also stops SMS campaigns; an SMS refusal is asked again at the send; excluded groups leave out by address and by number.

## What was left?
- A second tracking code in an open session goes to the form entry, while the visit keeps the first; utm tags replace the visit's (#19057).
- Visits by a campaign e-mail's own code are Direct in the channel split: the rule reads only `utm_medium` (`visitor-channel-rule.md`, #19058).
- People behind one address with the same code within 30 minutes share a visit; all IPv6 visitors count as one address (#19059).
- Not walked: a form sent with a differently written address, unsubscribing, a real send.

Related: docs/memory/visitors/visitor-channel-rule.md, docs/memory/platform/short-link-redirects.md, docs/memory/platform/email-campaign-report-hunt.md
