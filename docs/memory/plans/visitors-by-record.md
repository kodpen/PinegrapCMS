---
name: visitors-by-record
description: Plan (owner 2026-12-29): Visitors counts clicks by record (an article, a product), shows what rises and falls, and opens in six tabs with one row of controls; steps CI1-CI8
---

## What did the owner decide?
- Owner (2026-12-29, `workflow/decisions-made-product-464.md`): clicks are shown by article and by product; Visitors and the dashboard show which articles and products rise and which fall; the Visitors screen is redrawn with its figures in better groups. Approved on the sheets of `ui/visitors-modern-drawing/`.
- Why: every article of a detail page shares that page, so the Clicks section gave one row for all of them. An article is a collection's record, so it is counted apart from other forms, and a product apart from both.
- Owner (2026-12-29): the steps start now. The architect had put them after 2026.11.0 by its own call and took that back: nothing is put after a release unless he says so. A step is in the version open when it lands.

## What is counted by record?
- The record is what the page reports with `pg_track_content()` (`visitors/visitors-content.md`): a collection's record (`form`), a product, a product group. The first report wins, as today.
- `page_click_daily` gets two columns, `item_type` and `item_id`, and one key on them. The page's rows stay as they are and a record's rows are written beside them: a page's total is never summed from its records.
- The tag of `pg_page_clicks_beacon_tag()` carries the record inside its signed part, so a record cannot be named from outside.
- No identifier and no cookie, as today (`visitors/page-clicks.md`): no consent is asked.
- The past cannot be split: a record's clicks start on the day CI1 lands. Views by record exist already (`visitor_content_hourly`).

## What rises and what falls?
- The chosen period against the one before it, by views from `visitor_content_hourly`.
- A record rises or falls with a change of at least 25 % and at least 10 views between the two periods. A record under 20 views in the earlier period is left out, except a new one. "New": published in the period.
- Articles are listed with their collection and products apart from them; neither is mixed with other forms.
- The dashboard card uses the same rule, always on the last 30 days.

## Which steps?
- CI1 The counter by record: the two columns and the key in a migration step, the tag's signed record, the writer, the retention and the bound of rows a record and day. It measures rows and writes on a site with many records before it settles the bound.
- CI2 The frame: six tabs with their own addresses, the period field, the Overview tab. The old section addresses and the menu's links open the right tab.
- CI3 The Content tab: the rising and falling cards, the rule line, the records table.
- CI4 A record's own view.
- CI5 The dashboard card "Content moves".
- CI6 The record choice in the designer's Clicks layer (`visitors/page-clicks-designer-layer.md`).
- CI7 The other tabs (Visitors, Search, Conversions, Experience) in the frame's look, section by section.
- CI8 Close-out by the architect: the `[NEW]` line, the reference pictures of `ui/visitors-screen-look/`, this plan's lasting text into `visitors/` and `ui/`.
- Order: CI1 first, as records count only from its day; CI5 reads views alone and may run beside it; CI2 before CI3, CI4, CI6 and CI7, and after its menu sheet is approved (`visitors-by-record-screens.md`). A screen step opens its screen on a sandbox and measures its speed there.

Related: docs/memory/plans/visitors-by-record-screens.md, docs/memory/ui/visitors-screen.md, docs/memory/visitors/page-clicks.md
