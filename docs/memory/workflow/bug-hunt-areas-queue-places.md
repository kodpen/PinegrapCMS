---
name: bug-hunt-areas-queue-places
description: Bug hunt of Calendars › Queue places and desks (2026-12-08, #14341): one fault fixed (removed keys given again), one bug issue (#14342), what read clean
---

## What was the area?
- The walk-in queue's places and desks as staff set them up: `includes/fn/walk_in_queue_places.php`, `view_queue_places.php`, `edit_queue_place.php`, `queue_poster.php`, `assets/js/queue_place.js`, `tests/walk_in_queue_places_test.php`. The earlier hunt of the whole queue: `bug-hunt-areas-walk-in-queue.md`.

## What was fixed in #14341?
- Removing a service (or priority group) and adding one gave the new row the removed row's key (`s3`), in the same save or a later one, since the form posts only the rows left. Today's numbers of the removed service, the desks that served it and its report rows moved to the new service; the new service's count went on from the old one's. The highest key given is kept in `settings.key_top` {s, p}; new keys start above it (`walk-in-queue-places.md`).

## What became a bug issue?
- #14342: a service added after the desks is never called (Call next and Waiting read the desk's services, and a desk's services cannot be changed); a desk whose services were all removed serves nothing and still lets the queue open. The fix needs a choice: a desk edit drawer, a stricter "Open the queue", or new services given to desks.

## What read clean?
- Escaping of the place's name and address in the head, breadcrumb, title, list and poster; the CSRF token on every post; roles 0-2 on the three screens.
- The settings' bounds (`pg_waiting_int()`, cap, ahead, grace, Not here, keep days), JSON of a wrong shape, letters A-Z and their uniqueness, hours and days off through the Bookings helpers.
- Delete only with no number today (list menu and the function), Remove only a closed desk, staff ids cleaned, Add desk only with a known service.

## What was left, and why?
- An open place can be saved without services, hours or ways and stays Open (people are refused). Refusing that save changes the open rule: not done without a decision.
- After a refused Set-up save a wrong hour range is not shown again; the error names it. A small loss of typing, left.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/walk-in-queue-places.md
