---
name: bug-hunt-areas-membership-job
description: Bug hunt of the membership expiry job (membership_job.php, #14003): the three faults fixed, what read clean, what was left as a question
module: cron
---

## Which area did this hunt read?
- `membership_job.php`: the expiration warning e-mail and the removal from the membership contact group; tests in `tests/membership_job_test.php`.

## What did it fix?
- A failed warning was marked as warned (`contacts.warning_expiration_date`), so a mail server down during the run stopped the warning for good. Now a send that may still succeed is retried by the next run; one that can never leave (`pg_mail_last_error_permanent()`) is marked, and only that one sends the site a failure notice (`'notify_sender' => 'permanent'`). The log counts mails sent.
- Two member contacts of one address with the same expiration date got the same mail twice (the body names nobody). One mail per address and date in a run; both contacts are marked.
- A group link whose contact was gone was read through the joined `contacts.id` (empty), deleted nothing and was logged as removed on every run. The removal reads `contacts_contact_groups_xref.contact_id`.

## What read clean?
- Site time zone: init.php sets it before `$current_date`; a membership runs through its date and the group removal takes `expiration_date < today` (`membership-day-in-get-file.md`).
- Lifetime members (`0000-00-00`) are never warned nor removed (`decisions-made-product-19.md`).
- A renewal moves `expiration_date`, so a new warning follows for the new date; the window `[today, today + days]` catches a missed day.
- Overlapping runs: the `cron_runs` lock (`job-script-claims.md`). The subject holds only the config text and a date; no name is put into the mail.

## What was not changed?
- `opt_in` is not read: the warning is service mail, not marketing.
- The group removal deletes the link rows directly and announces no `contact_group.members_changed`, as most panel paths do.
