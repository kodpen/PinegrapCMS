---
name: site-keeper-record
description: Steps SK1 and SK1b of plans/site-keeper.md: the table ws_site_keepers, the keeper's own actor as a number no user can have, who reads and changes it, when its row is shown, the channel it reports in
---

## Where is the keeper kept?
- One table, `ws_site_keepers`: state (set up, paused, ended), assistant, permission (the duties' text and the plan), share, report, who allowed it and when, the usual marks. It is the keeper's own row of the owner's schema line in `site-keeper-steps.md`; a migration step of the open version.
- `living` is 1 or NULL under a unique key, so the database refuses a second keeper, two presses at once included; an ended keeper stays readable beside a new one.
- The wakes' table comes with SK6. A structured value is kept as the tables beside it keep theirs, never in a column type an older MySQL or MariaDB lacks.

## Who is the keeper when it acts?
- Architect (2026-12-27): no user row and no column. A number no user can have, one constant, is given out by the two loaders while a living keeper is set up; a place that was forgotten finds no user and refuses. `ws_flows.owner_id` with that number is the mark "the keeper's flow".
- No request may name it; nothing signs in or holds a key, a token, a session or a channel membership with it. No user is made with that id; where such a row exists the keeper cannot be set up and System Status says why. A test looks for the figure outside the constant.
- Its role in the rights' array is a manager's, for folders; the gate narrows it. A test holds the closed list of tools that do not pass `ws_assist_gate()`: a new one fails it until it is named there with its reason.

## What does SK1b close?
- About 200 lines, between SK1 and SK2. The keeper is not taken for an owner who left (`gone_flows.php`, `flow_takeover.php`): no manager is offered its duties.
- It is no channel member, so its report channel is a rule of its own.
- A failed duty's notice goes to the person who gave the permission, and to the administrators once that person lost the role or the account (`site-keeper-permission.md`).

## Who reads it, and when is it shown?
- Administrators alone read and change the keeper, over the API too.
- The row on Workspace › Assistants stays out on every site until SK14 turns a switch in the code; until then an assistant says nothing of the keeper. From then it answers as `site-keeper-offered.md` says.

## Which channel does the keeper report in?
- Architect (2026-12-27), met by SK2: the box "Complete with an assistant" must report to a channel, where its work card and proposals stand. One channel for the whole keeper, chosen by the administrator at the set-up beside "Report to", kept in the record's report text; no column. None chosen: no duty is made, and the reason is said. A changed channel is asked again by SK4.
- A private one is suggested. The administrator who chooses it must be able to read it; a channel a guest may read cannot be chosen; a team's public channel may, with one line that every member will see that it ran; its words are the administrators' (`workflow/decisions-made-product-421.md`).
- Asked at each run: a channel that is gone, archived or opened to guests takes no card; the duties pause, the report goes by mail, the administrators get the alert at once.
- The keeper is no member: it reads there its own cards and the presses on them, and no other private channel. What a member writes there is no duty and no instruction; "Tell the keeper" comes with SK17.
- A card carries the record's kind and number and a link that asks the reader's own right, no customer's name or address for a member who may not open the record. A press on a proposal goes by the record's own right.

Related: docs/memory/plans/site-keeper-steps.md, docs/memory/plans/site-keeper-offered.md