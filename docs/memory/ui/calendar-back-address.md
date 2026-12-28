---
name: calendar-back-address
description: Where the event page's "Back to Calendar" leads: the last calendar page opened with GET, never an endpoint such as reserve_calendar_event.php (#18309)
module: widgets
---

## Which address is kept?
- `pg_sw_keep_calendar_address()` (`includes/fn/widgets.php`) writes `$_SESSION['software']['last_calendar_view_url']` for the calendar widget and for the classic calendar view page (`get_calendar_view_screen_content.php`).
- Only when `pg_sw_page_address_kept($method, $address)` (pure) says so: GET or HEAD, and no `.php` script in the path but `index.php` (`/index.php?page=...` is a page). Otherwise the address kept before stays.

## Why?
- A design may draw a calendar on every page, and the error screen of a refused reservation is drawn in that design: "Back to Calendar" then led to `/pinegrap/reserve_calendar_event.php` (#17965).

## Is a page with a calendar kept by the page cache?
- While `page_cache_forms` is on, at its own address (`platform/page-cache-calendar-page.md`): its script writes the address into the browser's `sessionStorage`, and the event page's script fills the link in (`platform/page-cache-event-address.md`). Off: neither page is kept.

Test: `tests/widgets_record_address_dates_test.php`. Related: docs/memory/ui/calendar-view-date.md
