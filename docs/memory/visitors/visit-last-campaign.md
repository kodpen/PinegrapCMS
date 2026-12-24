---
name: visit-last-campaign
description: Which campaign names a visit that met two (the last), utm_medium=email beside the code on campaign e-mail links, what the cookie, Lead sources, short links and an edited campaign do with it (#19620)
module: seo, mail, email_campaign_create, lead_journey_store
---

## Which campaign names a visit?
- The last one (`workflow/decisions-made-product-24.md`): a `t=` code in the address of a request that belongs to an open visit is written on its `visitors` row by `init_tracking()`, as utm tags are. No new visit; the affiliate code stays. Before, Submitted Forms held the last code and Visitors the first (#19057).
- A code that only comes back from the cookie writes nothing on an open visit; a request without a code runs no added query.
- A day already in the daily summary keeps its split: a visit that runs over midnight and meets its second campaign after the day was summed stays under the first there.

## How is a campaign e-mail's visit an E-mail visit?
- `pg_mail_page_tracking_codes(…, true)` writes `t=<code>&amp;utm_medium=email` (#19058). Asked for by all three callers, each a commercial mail: campaigns, commercial automatic campaigns (`create_auto_email_campaigns()`) and a flow's marketing mail (`ws_flow_mail_page_html()`). A transactional mail gets no code and no tag; a plain text campaign gets neither.
- A link with its own `utm_medium`, an empty one too, keeps it. A link with other utm tags but no medium gets the medium; its tags stay. A link with a typed `t=`, to another site, or a merge field is not touched.
- `init_tracking()` read utm tags only with `utm_source`. A medium beside a code now counts without one (`pg_visitor_code_tags()`); a medium with neither is still not read.
- The medium belongs to its code: another code without a medium drops it, so a poster after an e-mail is no e-mail visit. Tags that came with a source stay beside a later code.

## What does the cookie keep?
- The code, for the days of Site Settings. The medium of a code alone is not stored in `cookies`: a later visit carries the code but is counted by how it came (Direct, Organic search).

## What about an edited or copied campaign?
- `pg_email_campaign_without_tracking_codes()` takes `utm_medium=email` out only right behind a code Pinegrap made, so a typed one stays and preparing again adds no second tag.

## What does Lead sources show?
- `pg_lead_visit_campaign()` copies the later campaign (code or utm tags) to the visit's `lead_visits` row, unless that row is already a lead's or customer's first or last touch: the campaign came after the act.

## What about a short link in an e-mail?
- One to an address of this site passes `utm_medium=email` on with the code (`router.php`), unless its own address has a medium; no other parameter, and nothing to another site.

Tests: `tests/visitor_last_campaign_test.php`. Related: docs/memory/visitors/visitor-channel-rule.md, docs/memory/visitors/campaign-channels-hunt.md, docs/memory/visitors/visitor-counter-dedup-key.md
