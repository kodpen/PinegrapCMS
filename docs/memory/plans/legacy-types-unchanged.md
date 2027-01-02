---
name: legacy-types-unchanged
description: Plan (owner 2027-01-01): a classic page type becomes a widget in the bulk move only when its pages look and answer as before; the list by kind and layout source; steps LT1-LT13
priority: 7
---

## Why?
- Owner (2027-01-01, agent channel poll 14736): "İkisini de beklesin": the release waits for this plan; since poll 14841 for it alone.
- Measured on both starting sites at 1,440 and 390 px: of 76 pages that convert, 10 look the same, 39 differ, 27 send a signed-out visitor to another sign-in address; no kind qualifies. Causes: `designer/legacy-types-causes.md`; figures and method: `designer/legacy-types-measured.md`.
- A page whose type is not converted stays classic and works: no site breaks today.

## What holds for every step?
- The aim is a converted page that looks and answers as the classic one, never a new behaviour.
- A type setting the widget cannot hold keeps the page `held`; no setting is dropped in silence.
- Done: the step's pages are the same on both starting sites at both widths, signed out and, where the page has content, signed in with content (a record for each form, an event, a filled cart).
- A measurement serves jQuery from the site: with outside addresses closed a classic page that loads it from the CDN is drawn without its scripts, and some figures of the first measurement may be wrong for that.
- No step adds a kind to `pg_ltd_type_kinds_measured()`; LT11 does.
- An access or personal-data fault is written on GitHub as the rule and a count only.

## Which steps are there? (claim as `[plan:legacy-types-unchanged] LT3 — …`)
- Landed: LT1 the sign-in address, LT2 the RSS icon, LT3 the sender-only setting and the tax boxes, LT4 the example `<system>` text and `site-search`, LT5 the record layout, LT7 the shop list and product page, LT8 and LT8b pages outside their flow, LT9 the account's security block and the comments, LT10 the starter layouts, LT12 the share buttons.
- LT5b (S) who sees the Edit link and an unfinished record on a converted record page: as classic.
- LT6 (M, ready) the calendar's month grid; the order form's columns, price heading and payment schedule.
- LT9b (M) after LT6: the items table of order preview and shipping method.
- LT7b (M, ready) on a `classic_page` page only, each with a trial on content made for it: a search lists what classic lists (no group, no single variant); a mixed group keeps classic's order; a missing product gives classic's words and status; the old `<page id>_query` address takes the word; a product group's address opens; a product page opened without a product draws the comment form.
- LT7c (S) after LT7b, on a `classic_page` page only: the stock layout's words are in the site's language; the RSS icon stands above the comments on a product group's address. In the same PR if a few lines, else after the release as known differences: `#catalog-top` stays on group links; a member without a display name sees the sign-in name in the review form.
- LT13 (S) the content move puts no extra `<div>` around a region's content, leaves plain text beside an element aligned as before and puts no line end between menu items.
- LT11 (M) last: the list holds pairs, a kind and where its layout comes from (own file taken whole, or the stock layout); a page of another pair stays `look`. The measurement is run again on the settled page, LT7b's cases with it; a shift of 1 px or less from a thumbnail's size on a phone is no difference. The pairs that are the same enter.

## Close-out
- By the architect: the rules to `designer/`, this file deleted. Pairs that still differ after LT11 are named to the owner.

Related: docs/memory/designer/legacy-types-causes.md, docs/memory/designer/legacy-types-measured.md
