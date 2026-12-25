---
name: install-starter-samples-owner
description: Who the classic starter's sample posts, team members and tickets belong to after an installation (the administrator, not counted as sent by visitors), and why its public layouts name no author
module: install_first_day
---

## Whose are the classic starter's sample records?
- The administrator the installation made. `pg_install_samples_owner_sql()` (`includes/fn/install_first_day.php`), run by `install/index.php` beside the new times, writes `user_id` and `last_modified_user_id` and empties `contact_id` on every row of `forms`.
- Symptom before: 23 whole records (and 4 drafts) named account 40, which no installation has, so the greeting and every count by `pg_form_visitor_sql()` took them as sent by visitors.
- `contact_id` has to go as well: the dump names contact 65, which it does not hold, and a staff account's record with the contact of somebody else counts as that person's.
- The owner is written as the design templates' samples are written (`pg_cf_seed_sample_records()`: the account, no contact), so those never counted either.

## Which installations write it?
- Only a new site from a starter folder or the baseline (`pg_install_writes_new_site_state()`); the baseline holds no records. A restored backup keeps its submissions' accounts and contacts.
- A site already running is not changed: no migration step, its samples go on counting (architect, 2026-12).

## Which starter layouts lost the sign-in name?
- Every Form List View and Form Item View in a folder that is not private, in both collections: blog lists and posts, the latest posts widget, forum lists and thread, and for members the classified ads lists ("Last Modified on <date>"). The forum's advanced search, switched off, lost its "Submitter" box.
- The line goes instead of naming the author: classic views have no field with the contact's name (`submitter_name` is the widgets' alone, `designer/submitted-form-system-fields.md`).
- Private pages keep `^^submitter^^`: `all-conversations`, `all-support-tickets`, `all-services-projects`, `news-1-select`.
- `tests/fixtures/turkish_default` has the same change; a `turkish_default` folder left on a server is the site's own and is not rewritten.
- `^^newest_comment_name^^` stays: it is the name shown with the comment.

Test: `tests/starter_samples_owner_test.php` fails on a layout of a page visitors or members read that binds `submitter` or `last_modifier`.

Related: docs/memory/ui/greeting-forms-from-visitors.md, docs/memory/platform/install-baseline-path.md
