---
name: membership-warning-subscribers
description: Who the membership expiration warning (membership_job.php) leaves out: a member whose running subscription sells membership days; late, cancelled or skipped, shared member number, PayPal
module: access_ending_mails
---

## Does the membership expiration warning go to a member whose subscription renews the membership?
- No. Architect (2026-12-31): a member whose subscription charged by the store sells membership days ("Add Days to Customer's Membership" over 0) and is `active` or `past_due` is left out, as a subscriber is of "Access Ends Soon" (`access-ending-mails.md`). Before #23991 every subscriber was told before each renewal that the membership ends.
- The rule: `pg_access_ending_membership_renewed_sql()`, beside the folder's; both take the statuses from `pg_access_ending_subscription_runs_sql()`. It is a condition of the job's one read, never a query per member. The Site Log's count of memberships that ended unwarned leaves the same members out.

## Is the next charge day compared with the end date?
- No, on purpose (the same decision). A running subscription leaves a gap only by a skipped renewal, and the skip says that itself. A date rule would send the warning in the skipped month, its page leads to buying again in most shops, and a second subscription would start.

## What about a late payment, or a subscription that is cancelled?
- `past_due`: left out; the failed payment's own mail speaks to the member.
- Paused, cancelled or ended (the tries used up): warned while the window is open. A member left out is not marked as warned (`contacts.warning_expiration_date`), so nothing keeps that mail back.

## How does the subscription, which has an account, meet the membership, which is a contact's?
- As a renewal does: the account's contact (`user.user_contact`), and every contact with the same member ID, whose end date the renewal moves too. A second contact of the same person would otherwise bring the mail back.
- Warned as before: a membership no account's contact holds, also when the subscription's account has no contact and its renewals extend the order's own.

## Who else is still warned?
- A member with a recurring profile kept by the payment service (`order_items.recurring_profile_id`): published behaviour, and the site does not know the profile's state for certain. The folder's rule does count such a profile.
- Everybody, while the site has no subscription tables (`pg_subscriptions_ready()`).

Related: docs/memory/commerce/access-ending-mails.md, docs/memory/commerce/memberships-hunt.md
