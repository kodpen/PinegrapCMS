---
name: legacy-types-unchanged
description: Plan (owner 2027-01-01): a classic page type becomes a widget in the bulk move only when its pages look and answer as before; the list by kind and layout source; steps LT1-LT12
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
- LT1 (S, started as its own PR) the sign-in address: a visitor goes where the classic page sent them, the registration or membership entrance or the login page, converted or not; the login page stands in only where a site has no page of that type.
- LT2 (S, started) the RSS icon under the content stays, in its place and on classic's condition.
- LT3 (M) what only the sender may see, and the tax boxes: a form item view's sender-only setting is carried as the widget's `submitter_only` (`pg_layout_widget_seed()`), the same answer for sender, watcher and editor, also from "Convert to design elements"; every access setting of the classic types is listed with where it goes; Tax number and Tax Office are hidden where classic hides them.
- LT4 (S) the move itself: `<system>` written in page content as an example stays text; the page `site-search` is saved.
- LT5 (M) after LT3, same files: the page's own record layout is read (column `layout` of the two form view tables).
- LT6 (M) after LT5: the calendar's month grid; the order form's columns, price heading and payment schedule.
- LT7 (M) the shop list's breadcrumb; the product page's added blocks, category menu, reviews and preselected option.
- LT8 (M) a page opened outside its flow answers as classic (message or sign-in); a record or event page without one answers 404 (architect, 2026-12-25).
- LT9 (M) with content: comments form and list on record and event pages; the account profile's signed-in devices and two-step verification first; the items table of order preview and shipping method.
- LT10 (S) the starter layout check refuses all 24 layouts: its reason goes to the architect before a fix.
- LT12 (M) before LT11, after LT2: the share buttons above or under the System region stay, in their place and on classic's condition (twelve page types, a public page, the design's position setting; the site's own code where the setting is advanced), from one function for both pages, as elements a designer can remove.
- LT11 (M) last: the list holds pairs, a kind and where its layout comes from (own file taken whole, or the stock layout); a page of another pair stays `look`. The measurement is run again and the pairs that are the same enter.

## Close-out
- By the architect: the rules to `designer/`, this file deleted. Pairs that still differ after LT11 are named to the owner.

Related: docs/memory/designer/legacy-types-causes.md, docs/memory/designer/legacy-types-measured.md
