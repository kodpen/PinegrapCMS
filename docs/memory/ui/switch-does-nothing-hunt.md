---
name: switch-does-nothing-hunt
description: Bug hunt of switches, check boxes and choice lists outside Site Settings that are saved and that nothing reads, or that do something else than their label says (2026-12-29, #23525)
---

## What did the hunt fix?
- Show start time / Show end time of an event: the Calendar and Calendar Event View widgets printed a hidden time (`calendar-upcoming-running-events.md`).
- Tooltip and popover placement Start and End: Bootstrap's JavaScript knows only `left` and `right` and threw, so the hint never opened. `pg_bs_tips.js` translates them.
- Text decoration, Overline: drew no line (`designer/overline-text-decoration.md`).
- The palette's Button offered "No styling" and Variant "None", which its render turns back into Primary (`designer/palette-component-atomic.md`).
- Catalog widget: "Search box width" and "Search label" where the design draws its own search form (`designer/list-search-sort-price-forms.md`).
- Comments widget: Time, "How long ago" where the layout prints another date (`designer/comments-widget-time-share.md`).

## How were suspects found?
- By program: each TINYINT and ENUM column a form writes, and each widget setting, against its readers outside the form, the export and the API's plain answer.
- By trying: one value flipped in the sandbox's database, the page fetched before and after, its lines compared (random ids taken out). No difference is a suspect, not a fault: a page with its own layout file, a design that draws the part itself or an empty list hides a working switch. Set `layout_type` to `system` and fill the data first.

## Where do such faults sit?
- A setting the classic page type reads and the system widget does not.
- A Studio choice whose value the runtime does not know.
- An option of the ready-made part, shown while the design draws that part itself: leave the row out, or say so under it.

## What was read clean?
- Product, offer, shipping, tax, marketplace, form, field, campaign, user and role columns, and the switches of Workspace channels, mail boxes, lists and profiles: each has a reader that acts.
- Tried and seen to act: catalog and form list, item view, comments, sign-in, sign-in area, my account and cart widgets; catalog, cart, checkout, calendar, folder and directory page settings.
- On purpose: the Ad Region widget ignores the region's transition; the item view's variant style gives way to a placed variant element (its help line says so).

## What was left?
- The "powered by Google Translate" switch waits for a decision (#23513).
- Readonly of an input is offered for check boxes, colours and files, where HTML ignores it.
- Read only, not tried: what acts when an order is placed, a form is sent or a mail goes out.

Related: docs/memory/ui/settings-folds-hunt.md, docs/memory/workflow/bug-hunt.md
