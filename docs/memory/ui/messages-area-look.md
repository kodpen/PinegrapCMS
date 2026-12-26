---
name: messages-area-look
description: Communication area look (MA12 #9363): pill tab strip, filter segments, notices under the strip, Sends figures and pills, Channels grid, old screens left inside
module: messages_area
---

## How is the tab strip drawn?
- As the segmented control the flow window has for Canvas and List (owner, #9295: "tablar boyle olsa ya"): `nav.pg-messages-tabs` > `.pg-seg` > `a.pg-seg-item`, each with its icon and `span.pg-messages-tab-label`.
- One line at any width: the strip is a size container; below 60rem of its own width only the open tab shows its label, the others their icon (the label kept for screen readers and as `title`); below 36rem it fills the line and the open label ends in an ellipsis (`messages-area-shell-hunt.md`).

## How are the filters and notices drawn?
- A filter of few choices is `pg_messages_seg_filter()`: links keeping the other filters, the default value left out of the address, the chosen one `is-active` with `aria-current="true"`. Several sit in `div.pg-messages-filters`, one wrapping row. Campaigns' channel and state; Sends' channel (source, state and period stay selects: too many choices).
- A notice is `pg_messages_note()`: an inner card row with a tone tile, the sentence and a quiet button to fix it, always under the strip, never above it. Campaigns' "SMS is not set up" (button "Set up SMS" for role <= 2), Sends' PHP mail() warning.

## How does Sends look?
- Figures are the report screens' figure cards (`pg_report_figures_html()`, `.pg-report-figs`), each with its tone tile: Queued blue, Sending violet, Sent teal, Failed rose, Outcome unknown amber.
- States are look A pills (`pg_messages_sends_pill()`: info violet, success teal, danger rose, warning amber, else gray); a row's channel is its tile and name; Retry and Delete are small icon buttons; Run now is a quiet button at the toolbar's right. The status column and filter read "Status": `lang('State')` is the geographic state in Turkish.

## How is a campaign's result drawn?
- Owner (2026-11-13, #2276 in the agent channel): "Sonuç kısmı biraz daha dolmalı bir bar gibi olabilir". `pg_messages_progress_html()`: a slim bar (120 px, shrinking on a phone) of the done share, the figure beside it ("1 / 2 · 50%"), the delivery note under them; teal when complete. Campaigns' Result, Sends' campaign rows and a queued SMS campaign (texts the provider took of those queued).

## How do the Channels cards stay even?
- `div.pg-messages-channels` is a grid, two columns and `grid-auto-rows: 1fr` from 768 px (one column, rows as tall as their text, below), the pill on the title line or, if too long, under the name, inside a padded `pg-card pg-messages-card`. Each card is an `a.pg-card-inner.pg-messages-channel`.

## Which old screens are still inside the area?
- Never carried over as they are; each is redrawn from `messages-area-drawing/messages-area.html` (removed once built; in git at `592ad1f18a`) by the step named.
- Campaign add and edit (`add_email_campaign.php`, `edit_email_campaign.php`, `view_email_campaign.php`, `send_email_campaign.php`): MA5, as the content step of New campaign.
- SMS campaign (`edit_sms_campaign.php`): MA5 beside the e-mail one; if MA5 leaves it, it is open look work (`look-open-work.md`).
- Profiles (`view_email_campaign_profiles.php`, `add_`/`edit_`/`duplicate_`/`import_email_campaign_profiles.php`): turned into flows by MA9; since MA9f they show only the profiles left and leave on a site with none ([[core/campaign-profile-screens-left]]); not redrawn.
- Automatic sends: a list on the table driver and the recipes card since MA8 (`messages-area-automatic-tab.md`). Campaigns stays on the table driver.
- The phone list (owner, #2255): one surface with rows split by lines, fixed in the shared driver for every list (`list-table-layout.md`). A campaign with no send time shows "—" (`pg_messages_campaign_start_time()` reads the zero date and the API's 1000-01-01 marker as none; before, "1 Jan 1000").

Related: docs/memory/ui/messages-area-shell.md, docs/memory/ui/messages-area-campaigns-tab.md
