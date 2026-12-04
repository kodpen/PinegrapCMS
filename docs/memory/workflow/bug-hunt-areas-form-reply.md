---
name: bug-hunt-areas-form-reply
description: Bug hunt of replying to a submitted form (2026-12-04): the Reply card, the Answered pill and Not answered filter, the Next up card's Reply row; what was fixed, what read clean, what was left
---

## Which area and files?
- Replying to a submitted form, built by FR1–FR4 (#12349, #12381, #12414, #12429): `includes/fn/form_reply.php`, the Reply card on `edit_submitted_form.php`, the pill and filter of `view_submitted_forms.php` (`includes/fn/submitted_form_list.php`), the Reply row of `includes/dashboard/v2/cards/queue.php`, and the API reply route read beside them.
- Hunted in the PR `[iş] Bug hunt — form-reply`.

## What was fixed?
- A user (role 3) with the forms right never saw the Next up card's Reply row, though All Submitted Forms and the Form submissions card show them the same unanswered submissions: the row was behind the managers-only `forms` figure gate. It is behind `submitted_forms` now (`ui/dashboard-v2-queue-card.md`).

## What read clean?
- No address, an invalid one, a deleted submission (the write checks `forms`), the mail refused (text kept in the box), a reload after sending (the screen redirects), a double click (the panel's global just-sent guard) on the card.
- The subject from the form name (whitespace and line breaks folded), From and Reply-To, the escaping of the reply rows and the address, who may reply on the card and the API, the pill and filter against the list, the row's count and link with the list's date range, the Turkish texts, the card at 390 px with a long unbroken reply.

## What was left?
- A custom form confirming on a record page built for another custom form counts as "a conversation on the site", so the card offers it and refuses a reply although that page never shows the record. No such site was found; not changed.
- "Answered" leaves out a reply written by the person who is the submission's own `user_id` (a staff member who submitted it): the rule of `data/form-reply-helpers.md`, not a fault.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/submitted-form-reply-card.md, docs/memory/ui/dashboard-v2-queue-card.md
