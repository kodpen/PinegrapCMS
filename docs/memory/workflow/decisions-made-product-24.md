---
name: decisions-made-product-24
description: Decisions list, product part 24 (2026-11-01 on): Visitors overview, daily summary, channel rule, last campaign names the visit, campaign e-mail visits, social likes, follows
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; its Parts line lists the files. Entries name the issue, the date and the reason.

## Visitors overview: one screen, a daily summary every day, the channel rule, Search Console joined to the pages (2026-11-01)
- Owner (2026-11-01, the Visitors overview, `ui/visitors-screen.md`): (1) the Visitors menu opens one overview screen with a period bar and sections; the saved-report builder stays as "Saved reports"; (2) the daily visitor summary is written for every day through yesterday whatever the retention period, the summary switch stays, retention alone decides removal; reason: every breakdown of the last 90 days scanned the raw table; (3) the channel rule is completed (paid, e-mail, AI assistants, organic, social, referral, direct) and the search-engine list brought up to date (the ENUM: `decisions-made-schema-10.md`); (4) the order and shipping report links stay in the Visitors flyout, a person with only the e-commerce reports right reaches them from the Ecommerce menu and sees no visitor figure; (5) the dashboards are not touched by the plan; (6) Search Console not linked: a small card linking to its settings; (7) alerts in the first phase, computed at render time, no table and no job.

## Which campaign names a visit that met two? (#19057, architect, 2026-12-24)
- The last one: a tracking code that arrives in an open visit is written on the visit, as a later link's utm tags are. No new visit is opened for it, and a code that only comes back from the cookie is no new campaign. Reason: a form entry stores the last code, so Submitted Forms named one campaign and Visitors the other; a new visit would raise the visit count.

## Are visits by a campaign e-mail's own links E-mail visits? (#19058, architect, 2026-12-24)
- Yes: the links Pinegrap writes its tracking code on also get `utm_medium=email`; a medium somebody typed stays. The channel rule is not changed, and days already in the daily summary keep their split. Reason: a mail program sends no referring site, so these visits read as Direct beside a code that names the campaign.

## Social Community template: likes, following members, member-to-member messages (#6296, owner, 2026-11-03)
- Owner (2026-11-03, `designer/design-template-social.md`, PR #6297):
- (1) Likes on a record: the template shipped 1.0.0 without them and they were put after 2026.11.0. Changed by the owner on 2026-12-28 (agent channel poll 615, `decisions-made-product-415.md`): they come in 2026.11.0 as a general feature, one table, off until a designer switches them on (`designer/record-likes-rules.md`); ActivityPub likes stay a number of their own; template 1.1.0 then uses them.
- (2) A member following another member: not now, a plan after 2026.11.0 (a follow table, a follow button on the profile, a viewer filter on lists); "Saved" stays the watcher filter.
- (3) Private messages between members: not built; the conversation stays member to site.
- Reason: all three are product behaviour and schema; the template ships without waiting; likes and follows are designed once as general features every template can use; private member messages bring a moderation load (blocking, reports, notifications). Step L of the plan waits for that plan; steps 1-8 go on.
