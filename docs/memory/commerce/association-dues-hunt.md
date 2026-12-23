---
name: association-dues-hunt
description: Bug hunt along an association's year: dues sold at the counter that reached nobody, the ending e-mail to a disabled account, what read clean, what is left
module: membership, local_order
---

## Do the dates, the counts and who may open what agree for an association that collects yearly dues?
- Yes on the paths tried (below), after the two fixes of #19089. One day decides everywhere: `contacts.expiration_date` is the last day that counts, `0000-00-00` beside a member ID is a membership without an end.

## What was wrong (#19089)?
- Create Order: a membership product sold with no contact on the sale took the money and extended nobody, and the finished sale said nothing. `pg_local_order_rights_warnings()` (`includes/fn/local_order.php`) now adds a warning to the result: a membership needs a contact, folder access needs that contact's account. The sale card shows it, `POST /orders` returns it in `warnings`. The sale itself still goes through.
- The membership ending e-mail (`membership_job.php`) went to a member whose account staff had disabled, with a link they could not sign in to. `pg_membership_warning_account_sql()` leaves them out of the mails and of the missed count. They are not marked as warned: once enabled again, they are written to.

## What was tried and read clean?
- A members-only page, calendar, calendar event, form PDF and a PDF file: open on the last day, for a running and for an honorary membership; refused from the day after.
- My Members, My Active Members and My Expired Members; the job that takes ended members out of the membership contact group and keeps the last-day and honorary ones.
- A late renewal at the counter: it counts from today and puts the member back into the group.
- Read in the code only: the entrance and confirmation screens, recurring payments, days taken back by a cancelled order, the membership conditions of a rule-filled contact group.

## What is left?
- Contacts import only creates: the member list exported, edited and imported again makes second contacts.
- A custom form has no "one answer per member" setting, so a vote form takes several answers from one member.
- Nothing is sent after a membership has ended; a rule-filled contact group (membership expired) with a campaign can do it.
- A contact whose member ID was cleared but whose end date stayed in the future gets those days added when a membership is bought again (`pg_order_membership_renewal_until()`).
- The dues in the reports, card and transfer payments and the meeting's sign-up were not run in this hunt.

Related: docs/memory/commerce/memberships-hunt.md, docs/memory/commerce/membership-one-year-hunt.md
