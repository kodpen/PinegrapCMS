---
name: job-outside-words-switch
description: After words from outside, what a job writes or publishes for people outside the team waits for a person unless the box's own switch (outside_texts) lets it; what the switch is and who turns it on
---

## What does the switch do?
- "May change the site, answer and publish after reading from outside": box key `outside_texts` on the Permissions tab under "May publish", off unless chosen (`ws_step_assist_normalize()`), no schema. Off: once the job knows words from outside (`job-outside-words-mark.md`), a change of what visitors read, an answer to a comment and a comment's publishing are left on the card. On: it is applied at once as the box allows ("read the supplier's page every morning and renew the product text").
- Without words from outside nothing changes, switch or not.

## Why?
- A page, a mail or a form record may hold a line that tells the assistant what to write; without the switch nobody had said that such words may stand on the site unread. The help text of the switch says it: what somebody wrote in a comment can then steer what visitors read.

## Which changes?
- Those of `ws_outside_texts_kinds()` (`job-outside-words-kinds.md`), on a site without content rules too. A file is in it (`content`, `picture`: what stands at its own address), every file, as whether visitors may open it is not asked. A price or a switch goes on; `page_publish` keeps its own rule.

## What stands before a change of the Site keeper's that the switch opens?
- Architect (2027-01-01): it goes with one yes of the second check, and that yes is not given the sources' quotes. Before it stand the reading's check of the sentences and, for news, the one question before it is applied (`site-keeper-news-alone.md`).

## Whom does it not reach?
- Claude and an application agent (`ws_content_rules_job_unseen()`): what they read is not seen here, so their words for visitors always wait. An MCP agent, and a job with web search, count as words from outside and are let through by the switch.
- A private read on a site with content rules (`content-rules-waits.md`) waits with the switch on too.

## Where does it hold?
- `rules_wait` 3 in the change's snapshot, set as it is stored (`ws_content_rules_stamp()`), refused by `ws_change_apply()` without a person's press, the end of the decision time included. A change stored before the read does not wait; turning the switch on later lifts nothing already marked.
- The job's journal and the row of the work card say why and name the switch (`ws_content_rules_outside_says()`; the row takes the change's `note`, `ws_assist_card_change_row()`).

## Who turns it on?
- A person alone: a draft written by an assistant or a connection keeps it as it was, a new box gets it off (`ws_step_person_switches()`, with "Publish without asking"). A box that applies with it on is tier 3 (`ws_flow_assist_box_tier()`).

Related: docs/memory/workspace/content-rules-waits.md, docs/memory/workspace/workspace-flows-assist-page-new.md
