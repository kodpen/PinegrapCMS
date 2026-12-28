---
name: booking-manage-meeting-address
description: The customer's manage page booking_manage.php shows the meeting address of a booking made through a meeting link, drawn by the same helper as the link's done card (issue #15172)
module: booking_links
---

## Where does the manage page show the meeting address?
- Last row of the facts list, "Meeting address", from `$bm_context['meeting_url']` (`pg_booking_message_context()`), only when it is not empty: a booking made through a meeting link (`source = 'link'`), not cancelled, whose member has a Meeting address on My meeting link.
- A link with `rel="noopener noreferrer"` and `target="_blank"`: the meeting site gets neither the page as opener nor its address with the manage token as referrer. A long address wraps (`text-break`).
- It is the present member's: a hand-over to a colleague with no address takes it away. The move step and an assistant's card say so before (`pg_booking_move_meeting_warning()`, #22572); the API does not.

## Who draws the row?
- `pg_booking_link_meeting_url_row($url)` (pure, `includes/fn/booking_links.php`): `<dt><dd>` HTML or `''`. Both `book_with.php`'s done card and `booking_manage.php` call it, so the two stay alike; the text key "Meeting address" is the done card's.

## What did it fix?
- Issue #15172: the manage page listed Service, With, Date, Time, Time zone, Place, Status and Deposit only. A customer who lost the confirmation mail could not find the meeting address again, though the mails (`^^booking_meeting_url^^`) and the .ics carried it; an online meeting showed only the business address as Place (now its service's Place, else that address: [[booking-service-place]]).

Test: `tests/booking_manage_meeting_url_test.php`.

Related: [[booking-link-page]], [[booking-meeting-link]]
