---
name: dashboard-goals
description: Plan (owner 2026-12-15): the new dashboard's My goals card past three goals and two spans: more goals, a ring that follows the card's size, more to count, a goal's history; the steps
priority: 6
---

## What is it for?
- Owner (2026-12-15, agent channel message 2399): "hedef belirleme widgeti 3 ile sınırlı ve çapı kısıtlı"; then, on the list of areas (message 2435): "gerekenleri yapalım".
- Today (`ui/dashboard-v2-personal-cards.md`): at most three goals, a span of a week or a month, eight things to count, a ring of one size. Kept in the person's own layout JSON; no table.

## What stays?
- A goal is the person's own, saved through `dashboard_personal_save` and cleaned by `includes/dashboard/v2/personal.php`; a locked role's card is read-only; a goal the person can no longer count is not drawn.
- Nothing is stored outside the layout JSON. A step that needs a column or a table stops and asks (Working mode 10).
- The look is the dashboard's drawn look (`ui/dashboard-v2-drawn-look.md`): the ring is `.pg-dash-goal-ring-dial`.

## How are the screens put together?
- The card: as many rings as its size holds in a wrapping row, then a quiet "+{n} more" that opens the card's list in the dashboard's drawer; the ring is 44 px on a small card, 64 on a medium, 96 on a large one (the card's own width decides, not the screen's). A goal is moved by its grip or with the arrow keys (`ui/sortable-init-pitfall.md`).
- The goal form (the card's existing form): Name, What to count, then "Only for" when the thing counted can be narrowed (a form, a product category, a page), Target, Span as a segmented control.
- A goal's drawer (opened by its ring): the ring large, the figures as value rows (reached, target, left, days left), the last six spans as the dashboard's bar chart with the target as a line, Edit and Delete at the foot.

## Steps (claim as `[plan:dashboard-goals] DG<n> — <topic>`)
- DG1 (M) More goals and spans: twelve goals at most; spans day, week, month, quarter, year; the ring follows the card's size; "+{n} more"; the order by grip and keys. Screen check: one, three, seven and twelve goals on each card size, dark and light, 360 px.

- DG2 (M) after DG1: more to count: new customers, average order value, returns, new members; "Only for" one form, one product category or one page, each behind the gate the person's cards already keep.

- DG3 (M) after DG2: a goal's drawer with its last six spans, counted on reading from the same queries (nothing stored); a bell line to the person, once a span, when a goal is reached.

- DG4 (S) after DG3: Close-out, by the architect.

## Open questions (asked when the step is claimed)
- A goal a site's administrator sets for everybody who may count it is not in this plan: it needs a place outside a person's layout, so it is asked of the owner first.
