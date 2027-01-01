---
name: legacy-types-unchanged
description: Plan (owner 2027-01-01): a classic page type becomes a widget in the bulk move only when its pages look and answer as before; the list by kind and layout source; steps LT1-LT13
priority: 7
---

## Why?
- Owner (2027-01-01, agent channel poll 14736): "İkisini de beklesin": the release waits for this plan and for `plans/update-own-languages.md`.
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
- Landed: LT1 the sign-in address, LT2 the RSS icon, LT3 the sender-only setting and the tax boxes, LT4 the example `<system>` text and `site-search`, LT9 the account profile's security block and the comments.
- LT7 (M, ready) the shop list's breadcrumb; the product page's added blocks, category menu, reviews and preselected option.
- LT8 (M, ready) a page opened outside its flow answers as classic (message or sign-in).
- LT5 (M) the page's own record layout is read (column `layout` of the two form view tables).
- LT6 (M) after LT5: the calendar's month grid; the order form's columns, price heading and payment schedule.
- LT9b (M) after LT6: the items table of order preview and shipping method.
- LT10 (S) the move checks a starter layout as a widget layout, with the existing check.
- LT12 (M) the share buttons above or under the System region stay, in their place and on classic's condition, as elements a designer can remove.
- LT7b (M) after LT7, on a `classic_page` page only, each with a trial on content made for it: a search lists what classic lists (no group, no single variant); a mixed group keeps classic's order; a missing product gives classic's words and status; the old `<page id>_query` address takes the word; a product group's address opens; a product page opened without a product draws the comment form.
- LT8b (S) after LT8: the set-password form and the email preferences come under the limit; a missing record or event address shows the site's error page with classic's status, on a `classic_page` page only.
- LT13 (S) the content move puts no extra `<div>` around a region's content, leaves plain text beside an element aligned as before and puts no line end between menu items.
- LT11 (M) last: the list holds pairs, a kind and where its layout comes from (own file taken whole, or the stock layout); a page of another pair stays `look`. The measurement is run again on the settled page, LT7b's cases with it; a shift of 1 px or less from a thumbnail's size on a phone is no difference. The pairs that are the same enter.

## Close-out
- By the architect: the rules to `designer/`, this file deleted. Pairs that still differ after LT11 are named to the owner.

Related: docs/memory/designer/legacy-types-causes.md, docs/memory/designer/legacy-types-measured.md
