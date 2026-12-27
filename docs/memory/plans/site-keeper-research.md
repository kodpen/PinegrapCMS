---
name: site-keeper-research
description: Site keeper, what other products give such an agent (web research, 2026-12-27): what was taken into the plan and in which step, what was left out and why, the sources
---

## What was looked at?
- Owner (2026-12-27): "başka neler eklenebilir araştır". Three searches: agents that run a site or a store, guards for unattended agents, upkeep agents. Most sources are the makers' own pages, so their figures are claims; what follows was taken for its sense, not on their word.

## What do others do?
- Wix's AI Custom Agent wakes on a site event or a schedule, and in its beta every action waits for an approval, whatever the switch says; its help warns that a task is not carried out the same way every time, and it is closed to new accounts since September 2026.
- SiteGround's store agent acts only after "Power Mode" is turned on. Bluehost's guide keeps prices, the brand's voice and the last word with the person.
- Guides for unattended agents agree on four parts: a gate that looks at a tool call's arguments before it runs, a kill switch that really stops, a cost budget that stops when it cannot tell whether it is under the limit, and a record of every act; and on backups the agent cannot reach.
- Upkeep agents go through a site on a schedule for broken links, missing alt texts, titles, schema, redirects and articles that lose readers, rank the work by a page's visits, and apply only low-risk fixes by themselves.

## What was taken into the plan?
- The share fails closed (step SK7): when the allowance cannot be read, there is no run.
- Backups are out of reach (`site-keeper-permission.md`, never in a permission): the keeper reads, changes and deletes no backup; its restore points are the journal's.
- A person may keep a duty at the level "Proposes" on the permission step; its changes then wait on a card with a notification. That is the person's choice at set-up, not a question at a run.
- A duty's way (SK10): after the trial week the keeper writes into the duty's notebook page the steps it settled on and follows them; a changed way is named in the summary. This answers "not the same way every time".
- A ready duty "Keep the site tidy" (SK13), on the upkeep kinds the assistant box has (`workspace/workspace-flows-assist-upkeep.md`): broken links, missing alt texts, titles and descriptions, redirects for addresses that are gone, articles that lose readers. At once only a known broken inner link and the like; the rest by the duty's level.
- Work is ordered by a page's visits, so the share is spent where visitors are.

## What was left out, and why?
- An approval queue as the rule: the owner fixed one permission and no question at a run; the trial week, the levels and the second check stand in its place.
- Writing to other sites for links, and reviews or posts under a made-up name: outward mail to strangers and a false voice.
- Prices and discounts changed by itself: "Do not touch" by default.
- A separate agent product beside the site's parts: Wix closed its own to new accounts; the keeper is the site's flow engine with one permission.

## Which sources?
- https://support.wix.com/en/article/ai-tools-about-the-ai-custom-agent and https://support.wix.com/en/article/ai-custom-agent-creating-a-task
- https://www.siteground.com/academy/ai-store-manager and https://www.bluehost.com/blog/how-to-manage-ai-built-online-store/
- https://pushary.com/de/blog/is-it-safe-to-run-an-ai-agent-unattended, https://dev.to/dcyfr/kill-switches-for-autonomous-agents-1b6i, https://www.icaew.com/insights/viewpoints-on-the-news/2026/jul-2026/setting-up-an-ai-agent-correctly-part-2-six-safeguards, https://builtin.com/articles/ai-agent-kill-switch
- https://ahrefs.com/blog/automated-seo/ and https://www.siteimprove.com/blog/how-to-automate-website-maintenance/
- Not found by these searches: abandoned carts, replies to reviews. The OWASP list for agents is read at SK0 (`site-keeper-review.md`).
