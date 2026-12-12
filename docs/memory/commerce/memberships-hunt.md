---
name: memberships-hunt
description: Memberships bug hunt (#15167): cron fatal, signed-out confirmation, Ended pill, staff notice subject, binned warning page; what read clean and what was left
module: signin
---

## Which area did this hunt read?
- `membership_job.php`, `membership_confirmation.php`, `get_membership_confirmation_screen_content.php`, `get_membership_confirmation_screen()` in `includes/fn/forms.php`, the staff notice in `pg_member_activate()`, the contact form's Membership Access row, Site Settings › Accounts and sign-in › Registration and membership. The entrance was hunted before: `designer/membership-entrance-hunt.md`.

## What did it fix?
- The membership job died when run from cron: a CLI run has no `REQUEST_URL`, and a warning page holding a custom form (the starter footer's newsletter form) read it. No member was warned or taken out of the membership contact group. The job now defines it before rendering, as `seo_analyze_job.php` does.
- `membership_confirmation.php` told a signed-out visitor "you are now logged in" with empty Email and Username lines, and printed the confirmation page of a membership folder without its access check. A signed-out visitor now goes to the membership entrance, `send_to` kept (`pg_membership_confirmation_entrance_path()`).
- Contact edit, Membership Access row: past the expiration date the line reads "M100, ended on <date>" with an amber "Ended" pill; the last day still counts (`pg_contact_form_membership_state()`).
- The staff notice to the Membership e-mail address is titled "Membership Confirmation", no longer "Registration Confirmation".
- An expired membership is still activated, but the confirmation screen and the staff notice now say the membership ended on its date and member pages stay closed until renewal: `membership-expired-activation.md` (#15178).
- The warning job mailed its page while it sat in the Recycle Bin. Architect (2026-12-12, #15179): a binned page counts as no page (`pg_membership_warning_page_state()` with `pg_recycle_page_binned()`), as a deleted one does.
- With a binned page no warning goes out and no member is marked as warned, so those still in the window are warned once the page is restored. Each run writes one Site Log line saying the page is in the Recycle Bin. Group removal runs as before. The settings card's Page picker already shows a binned page with a red "This page is in the Recycle Bin" note.

## What read clean?
- The warning's once-per-date mark, the duplicate-address skip, the permanent-failure mark (a PHP mail() transport failure counts as permanent: `core/mail-queue-permanent-errors.md`).
- Group removal: lifetime members kept; link rows of deleted contacts removed.
- The settings card: Subject, Page and Days drawn under the switch, refused page and day count (`security.save.php`). The signed-in confirmation at 1440 and 390 px.

## What was left, and why?
- A recurring profile's disabled-mail job has the same `REQUEST_URL` fatal: issue #15168 (outside this area).
