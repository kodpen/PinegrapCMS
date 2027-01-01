---
name: membership-one-year-hunt
description: Bug hunt over one year of a membership on a moved clock (#18484): what an ended member is told, from which day a returning member's new days count, what read clean and what was left
module: membership
---

## What does an ended member see now?
- An album for members (`get_photo_gallery.php`): "Your membership ended on <date>", answered with 403 (`pg_membership_album_refusal_message()`). Before, it said the membership "could not be verified".
- My Account (both templates): "(Ended)" after a past Expiration Date. A page with its own saved layout keeps its text; the layout converter drops the condition.
- Every account page (classic with any layout, the Account widget, the built-in screen) starts with `pg_membership_account_note()` (#19352): the end date and the link the refusal offers to buy again, else "Please contact us". An account without a member ID reads that it has none, only when its start page or the site's page after the sign-in is for members. A widget that is no account page (a greeting in a header) says nothing.
- A members' page (`get_page.php`): "Your membership ended on <date>" and a "View your membership status" link to the account page the member may open, the designed one first (`pg_membership_page_ended_message()`, `pg_membership_account_page_url()`); no account page, no link (#18455).
- After it a link to where membership days are bought again, the last order that sold them or the product's page (`pg_order_access_last_order()`, `order-access-after-sale.md`), or what awaits payment; the site has no setting that names a renewal page.
- The page's feed, calendar file and PDF address, and `get_file.php`, keep "could not be verified": `pg_membership_page_view()`.

## What when staff give an ended member a later date?
- Architect (2026-12-23): a save that starts an ended membership again puts the contact back into the membership contact group, as a renewal does, and the notice names the group. An unticked box is no exception: it is empty for every ended member; staff who do not want the group untick it in the next save. The e-mail consent does not change.
- The rule is `pg_membership_restarted()` for every writer of the end date; `pg_membership_restart_join()` joins, after the ticked groups are saved. The contact form (`edit_contact.php`) calls it, and so does a contact change approved in the Workspace (`ws_change_write_contact()`), after its UPDATE; so does Import Contacts for an updated member. The Site API writes no end date.

## Does a returning member get the days of an old end date back?
- Only with a member ID. Staff clear a leaver's member ID and the end date stays on the contact: without an ID there is no membership, whatever the date says, so the new days count from today. Before, the days left were added to the new year.
- `pg_order_membership_counted_end($member_id, $end)` is the one rule (no ID: no end); a sold renewal (`pg_order_membership_renewal_until()`) and the reward program's days (`pg_order_reward_membership_until()`) ask it, so do a linked member number and the receipt's line about the membership.
- The same at the order and at the payment (`access-opens-when-paid.md`): both go through `pg_order_complete_line_membership()`.
- Two lines of one order still add up: the first gives the contact a member ID, the second counts from the end the first wrote.

## What read clean?
- A renewal before the end or on the last day counts from the old end, a late one from today, both in calendar days; a lifetime membership stays lifetime.
- Access runs through the last day in the site's time zone and ends at its midnight.
- The reminder goes once per end date and address, with the right date. The daily job takes the member out of the membership contact group on the first day after the end.
- Lists that compare with `CURRENT_DATE()` agree with PHP's `date()`: `init.php` sets the session's `time_zone` from the site's.

Related: docs/memory/commerce/memberships-hunt.md, docs/memory/commerce/membership-expired-activation.md, docs/memory/commerce/order-cancel-membership-days.md
