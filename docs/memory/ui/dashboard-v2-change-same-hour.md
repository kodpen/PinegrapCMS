---
name: dashboard-v2-change-same-hour
description: New dashboard cards set today so far against yesterday up to the same time of day, and say so beside the change: the shared windows, the label, which cards use them
---

## Which window is a card's change compared with?
- The period runs to now, so the window compared with stops at the same time of day: today at 10:30 against yesterday to 10:30, seven days against the seven before with their last day to 10:30, a year back the same (beside a 29 February: `platform/end-of-month-hunt.md`). A whole day there read "down" every morning.
- `pg_dashboard_v2_shop_windows_at($period, $compare, $now)` in `cards/shop.php` gives the windows from the moment (`pg_dashboard_v2_shop_windows()` with `$now`, #17112). Ecommerce Summary and Recovered carts read it; Recovered carts ran to midnight before #17144 (issue #17117).
- Form submissions has its own window (`pg_dashboard_v2_forms_window($period, $midnight, $now)`, `before_to`): the period before is counted up to the same time of day since #17144; before, it was the whole of yesterday.
- Visitor Summaries does the same by the hour (`cards/visitors.php`). The Pipeline card compares an equal length just before its start, not the same hours. The greeting figures' "yesterday N" note is yesterday whole, as its words say.

## What does the change say it is compared with?
- `pg_dashboard_v2_change_text($change, $period, $compare, $now)` in `run.php` writes the change, then `pg_dashboard_v2_compared_text()`: "vs. yesterday until 10:30", "vs. a year ago until 10:30" for Today; "vs. the 7 days before" or "vs. the same days last year" for longer periods; nothing with compare off. The time is the site's, as the windows.
- Used by Ecommerce Summary, Recovered carts and Form submissions (which always compares with the period before). Tests: `tests/dashboard_v2_shop_cards_hunt_test.php`.

Related: docs/memory/ui/dashboard-v2-shop-cards.md, docs/memory/commerce/cart-recovery-figures.md, docs/memory/ui/dashboard-v2-forms-card.md
