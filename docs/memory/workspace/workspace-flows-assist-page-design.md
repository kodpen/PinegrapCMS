---
name: workspace-flows-assist-page-design
description: The area "Page design" of a flow's assistant job: which page tools it has, the proposal under its work card, who presses it, what "Applies" does and how the job waits for it and closes it
---

## What does the area "Page design" do?
- On the box's Permissions tab: Off, Reads, Proposes, Applies (`page_design`), narrowed to a folder as the other page areas. Code: `includes/workspace/assist_design.php`, tests `tests/workspace_assist_design_test.php`.
- The job gets the windows' own page tools (`pg_design_ai_tool_run()`), each behind `ws_assist_gate(…, 'page', 'design', …, 'page_design')`, by the instruction's words or `load_tools` (group `design`). Only when the person the flow runs for has the Designer role.
- What they change is one page proposal (`design_proposals`) a page, under the work card's message. The published page stays as it is until somebody presses "Apply to the page".

## What has a job no tool for?
- What reaches past its page: the design's own details and variables (`design_details`, `move_to_variables`), and new pages, folders, forms and site parts (`add_*`). A test asks for a new page tool to be given or listed.
- A page's address asks for "Changes that cannot be undone". `place_photo` needs "Pictures and designs", as its photo comes from `find_photos`.

- A new page tool has three lists: `ws_assist_design_tool_kinds()`, `ws_outside_words_inside()` (words of the team) and `ws_assist_told_reads()` (who is told the job's words: the page's id).

## Who presses the proposal?
- Whoever may change the page: a designer who writes in the report channel; where the box names people, one of them (`ws_assist_design_may()`). Not only the person the flow runs for, and never an application.
- Who may open the page but not change it sees the proposal without a button, with "It waits for somebody who may change the page."; who may not open the page sees no proposal, and "A record" on the card.
- `pg_design_ai_decides()` asks this at every way in: the workspace's buttons, the editor, the API and a request's whole set.

## When is a box refused?
- As the flow is published: it proposes page designs and none of the people it names has the Designer role (with "Everyone approves": one of them has not). Never as it runs, or a running flow whose decider lost the role would stop; its card says who it waits for.

## What happens at "Applies"?
- The job writes the design at once in the name of the person it runs for (`ws_assist_design_write()`, `steps.by_job`). Not with a second pair of eyes, outside the box's hours or for an address the site keeps proposed: then it waits as a proposal. So does one whose page is open in the Studio, with the reason in the job record.
- "Take it back" and "Undo this run" for 7 days, by whoever may change the page, while nobody saved over it.

## How are several approvals counted?
- "Everyone approves" and "Apply none" count a press with the job's other changes (`ws_assist_decide_count()`), the design under its negative number. The last yes writes it, in the name of who pressed last; under "Apply none" one refusal closes everything. The editor does not apply such a proposal.

## How does the job count and close it?
- `ws_assist_design_rows()` gives the proposals as rows of the job's changes, with a negative id: they count in the limit, the day, the card, the run record and the outcome. A page is one change.
- The card's row has no button and is left out of "Approve all"; it says "decided under this card".
- Applied, dismissed, applied in the editor or no longer fitting: the job goes on (`ws_assist_design_decided()`). When the decision time ends they are closed, or written where the box applies then and the area is at "Applies".
- A further answer's proposal for the same page replaces the one that waits. A trial keeps none and says the page.

## What has a box saved before the area?
- What its preset means now: "Content editor" proposes, "Full access" applies, "Reads only" and a box of its own levels are off. `ws_assist_areas_late()` lists such areas, and `ws_assist_area_maps()` tells the tab.

Related: docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/designer/assistant-talk-page-design.md, docs/memory/workspace/workspace-flows-assist-deciders.md, docs/memory/workspace/workspace-flows-assist-made.md
