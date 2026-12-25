---
name: membership-expired-activation
description: An expired membership is still activated; the confirmation screen and the staff notice say it ended (pg_membership_ended(), the rule shared with the contact's Ended pill)
module: forms
---

## Is an expired membership refused at activation?
- No. Architect (2026-12-12): the account opens as before, because it is also used for orders, and a renewal opens the member pages with no second activation. Refusing would change running sites.

## What does the visitor see instead?
- The membership confirmation content (`get_membership_confirmation_screen_content.php`, on the default screen and in a designed page's system region) starts with: "The account is open, but its membership ended on <date>. Member pages stay closed until the membership is renewed." Built by `pg_membership_confirmation_ended_notice()` in `includes/fn/forms.php` (#15178).
- The staff notice to the Membership e-mail address prints the same content (`pg_member_activate_write()` calls `get_membership_confirmation_screen(HOSTNAME_SETTING)` after sign-in), so it says the same.
- Before, the screen only confirmed; a site's own page text could say "upgraded" and the member page then refused the visitor.

- A designed page (membership widget) redirects with a notice of its own: `pg_membership_activated_notice()` (`includes/fn/membership.php`) puts the same "ended" sentence there, before the site's own message when it has one (#18484). Before, it said "Your membership is active".

## Which rule says a membership has ended?
- `pg_membership_ended($expiration_date, $today)`: the date (stored Y-m-d or as a panel form shows it) is before the site's today. The last day still counts; empty, `0000-00-00` or no real date is a lifetime membership. The contact's Ended pill (`pg_contact_form_membership_state()`) uses the same function. Tests: `tests/membership_confirmation_ended_test.php`. (confirmed 1, 2026-12-25)
