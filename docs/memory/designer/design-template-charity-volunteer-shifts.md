---
name: design-template-charity-volunteer-shifts
description: Charity template 1.1.0 (TR7): the public Volunteer Shifts page linked from Get Involved, the offer's free-days field a volunteer programme reads, My Account's My Shifts, its features
---

## What did 1.1.0 add?
- Page `volunteer_shifts` (public, name `volunteer-shifts`, built in `pinegrap-charity/volunteer.php` after `volunteer`): "How shifts work", four step cards (send your application, get approved, pick your shifts, check in on the day) that slide up one after another (`_fx` slide-up, view, stagger 120 on the row); then "What you can do on your shift list" beside a box leading to My Account and the volunteer page.
- Its Turkish says "siz", as the rest of the template does (`test_charity_volunteer_shifts_page_says_siz`).
- Linked from the footer's Get Involved column ("Volunteer Shifts", after "Volunteer") and from the volunteer page's header ("How volunteer shifts work").
- `features`: `forms`, `commerce` ([[design-template-features]]). Volunteer shifts have no switch in Settings › Features.

## How does the template meet the volunteer programmes?
- The offer form (`volunteer_form`) asks "Days I am usually free": boxes named `free_days`, valued with `lang('Monday')` … `lang('Sunday')`, which `pg_volunteer_weekday()` reads in the site's language ([[core/volunteer-programmes]]).
- Nothing is made at Publish: the operator adds a programme in Contacts › Volunteers and names the volunteer page as its Application form, `skills` and `free_days` as its fields. Offers then become applications.
- My Account (`my_account` widget) gets a "My Shifts" block, shown by `has_volunteering`, holding the `volunteering` section ([[core/volunteer-account-list]]). The offer record pages (`volunteer_view`, My Volunteering) are unchanged.

## Which tests cover it?
- `tests/design_template_charity_volunteer_test.php`: `test_charity_volunteer_free_days_field`, `test_charity_volunteer_shifts_page`; the page key list in `design_template_charity_test.php`.

Related: docs/memory/designer/design-template-charity.md, docs/memory/core/volunteer-signup.md
