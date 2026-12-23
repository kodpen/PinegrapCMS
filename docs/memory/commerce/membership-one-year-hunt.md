---
name: membership-one-year-hunt
description: Bug hunt over one year of a membership on a moved clock (#18484): what an ended member is told in an album and on My Account, what read clean and what was left
module: membership
---

## What does an ended member see now?
- An album for members (`get_photo_gallery.php`): "Your membership ended on <date>", answered with 403 (`pg_membership_album_refusal_message()`). Before, it said the membership "could not be verified".
- My Account (both templates): "(Ended)" after a past Expiration Date. A page with its own saved layout keeps its text; the layout converter drops the condition.
- A members' page still says "could not be verified": issue #18455.

## What read clean?
- A renewal before the end or on the last day counts from the old end, a late one from today, both in calendar days; a lifetime membership stays lifetime.
- Access runs through the last day in the site's time zone and ends at its midnight.
- The reminder goes once per end date and address, with the right date. The daily job takes the member out of the membership contact group on the first day after the end.
- Lists that compare with `CURRENT_DATE()` agree with PHP's `date()`: `init.php` sets the session's `time_zone` from the site's.

Related: docs/memory/commerce/memberships-hunt.md, docs/memory/commerce/membership-expired-activation.md, docs/memory/commerce/order-cancel-membership-days.md
