---
name: recurring-calendar-days
description: Recurring start dates are counted in calendar days with pg_calendar_days_later(), never time() + 86400 * N, so a clock change does not shift the date
module: core
---

## How are recurring start dates computed?
- With `pg_calendar_days_later($days, $now = null)` (`includes/fn/core.php`): `mktime()` with the day number moved, same local time of day.
- Callers: the recurring start date shown in `get_shopping_cart.php`, `get_order_form.php`, `get_express_order.php`, saved by `shopping_cart.php`, `order_form.php`, the cart widget (`_pg_cart_recurring_defaults()`, `includes/fn/widgets_cart.php`), and the legacy gateway profile start in `submit_order.php` (date expression only; that gateway code stays frozen otherwise).
- Express Order (`express_order.php`) and the cart (`cart_action.php`) store the start date `_pg_cart_recurring_defaults()` gives, for a schedule the customer cannot set. The order form widget opens with its own, `_pg_of_schedule_values()`; both take the clock as their last argument, so a test gives it.

## Who writes a line's schedule?
- `add_order_item()` writes none; the cart that shows or sends the line does, only where `_pg_cart_recurring_needs_defaults()` says so (blank, or passed and not the customer's to set). The storefront API: `api_storefront_cart_schedules()`, at every refresh of the cart. A line without a schedule is charged today and makes no subscription.
- A start date the shopper chose and that has passed: the website refuses it at checkout ("Start Date may not contain a date in the past."). No API call takes a date, so `api_storefront_cart_schedules()` moves it to the product's own day and keeps the period and the number of payments.

## Why not time() ± 86400?
- A day across a daylight saving change lasts 23 or 25 hours. In the hour before midnight across a change a start date `time() + 86400 * N` came out a day off. Tests: `tests/calendar_days_later_test.php`.

## Where else does the same trap live?
- A repeating event's later dates end by days and clock time, `pg_calendar_occurrence_window()`, never the start plus the first date's seconds (`calendar-reserve-occurrence.md`).
- ERP overdue reminders use their own `erp_overdue_calendar_slot()` (`erp/erp-overdue-reminders.md`). New day arithmetic on local dates uses `pg_calendar_days_later()` or `mktime()` with the day moved.
