---
name: job-outside-words-switch
description: After words from outside a job's texts and pictures for visitors wait for a person unless the box's switch "May change the site after reading from outside" (outside_texts) is on
---

## What does the switch do?
- Box key `outside_texts` on the Permissions tab under "May publish", off unless chosen (`ws_step_assist_normalize()`), no schema. Off: once the job knows words from outside (`job-outside-words-mark.md`), a change of what visitors read is left on the card. On: it is applied at once as the box allows ("read the supplier's page every morning and renew the product text").
- Without words from outside nothing changes, switch or not.

## Why?
- A page, a mail or a form record may hold a line that tells the assistant what to write; without the switch nobody had said that such words may stand on the site unread.

## Which changes?
- Those of `ws_content_rules_kinds()`, any text field: the one list, shared with the content rules, but this holds on a site without rules too. A file is in it (`content`, `picture`: what stands at its own address), every file, as whether visitors may open it is not asked. A price or a switch goes on; `page_publish` keeps its own rule.

## Whom does it not reach?
- Claude and an application agent (`ws_content_rules_job_unseen()`): what they read is not seen here, so their words for visitors always wait. An MCP agent, and a job with web search, count as words from outside and are let through by the switch.
- A private read on a site with content rules (`content-rules-waits.md`) waits with the switch on too.

## Where does it hold?
- `rules_wait` 3 in the change's snapshot, set as it is stored (`ws_content_rules_stamp()`), refused by `ws_change_apply()` without a person's press, the end of the decision time included. A change stored before the read does not wait; turning the switch on later lifts nothing already marked.
- The job's journal and the row of the work card say why and name the switch (`ws_content_rules_outside_says()`; the row takes the change's `note`, `ws_assist_card_change_row()`).

## Who turns it on?
- A person alone: a draft written by an assistant or a connection keeps it as it was, a new box gets it off (`ws_step_person_switches()`, with "Publish without asking"). A box that applies with it on is tier 3 (`ws_flow_assist_box_tier()`).

Related: docs/memory/workspace/content-rules-waits.md, docs/memory/workspace/workspace-flows-assist-page-new.md
