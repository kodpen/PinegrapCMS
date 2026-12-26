---
name: speed-census-panel-content-cuts
description: The cuts A to P of the content and forms speed census: which query in which function repeats, the set read in its place, the index question on email_recipients, where pg_db_keeping() would help
---

Letters belong to the table in [[speed-census-panel-content]]. A cut not marked done was not tried; its size is the count less the repeats.

## Which cuts serve several screens?
- B, folder rights: `pg_folder_edit_access()` (`includes/authentication.php`) walks to the root with one or two queries a folder, asked again for each form, page or comment. Submitted Forms: 883 of 1,089, the whole folder tree four times. Cut: the user's `aclfolder` rows and the folder parents read once a request. It takes any user id: key by user, drop after a write.
- C, `validate_calendar_access()`, `validate_calendar_event_access()` (`auth.php`): one query a calendar, up to four times each. Cut: the user's ids read once. The same of `validate_contact_group_access()`: done, `core/contact-group-rights-read-once.md`.

## Which are one screen's?
- A, Calendars: `get_calendar_event()` (`calendar.php`) runs three queries a date: the event, its places left, its locations. 60 daily events on 34 days are 3 x 2,040 (6,159 in all, a User 6,349; an earlier reading gave 6,397). The event and locations are 60 distinct questions.
- A in its own file: `includes/fn/calendar_event_reads.php` takes the ids `get_calendar()` has already read and makes three `IN (...)` reads; `get_calendar_event()` gets an optional third argument with those rows. `calendar.php` then changes in that argument and the two callers (month `details`, week `$event_detail`), after 20779 and 20842.
- D, `pg_designer_screen_render()`: for each page of the design `pg_cf_load_page_form_settings()`, `pg_of_page_group()`, `pg_page_bundle_hold()`, and `SELECT draft_folder_id` 121 times: `pg_page_draft_folder_id()` keeps only a found folder, so a site with no draft asks each time. Keep the 0 too, except after `$create`.
- E, `get_number_of_contacts()` a group, twice on Contacts (dialog and column); Create Campaign counts a group at a time. One grouped read.
- F, `pg_page_form_type_fields()` (`page_form.php`): two calendar queries a calendar though the page is no calendar; the group list built three times.
- G, `pg_user_list_row()`: `pg_login_lock_state()` is six queries a user, folder rights two. Read `waf_rate` for the 60 keys at once.
- H, `pg_course_list()`: eight queries a course. I, a menu's items: done, `data/menu-tree-queries.md`.
- J, `pg_submitted_form_fields_markup()`: options a field. K, two loops of `edit_user.php`. L, `ws_rights()` a person.
- M, a page's row a line (`pg_email_design_copy_source()`, `pg_page_record_name()`). N, `pg_messages_campaign_email_rows()`: recipients a campaign.
- O, Visitors: `pg_visitor_summary_range()` 35 times the same; the site's totals 34 times for a few windows (a share for each source list); `pg_visitors_traffic_notes()` a query a day; `pg_sw_widget_pages()` 21 times.
- P, Dashboard cards: 15 `connect_apps`, 13 `config_text`, 12 `information_schema` reads, one name each.

## What matters with many rows?
- 30,000 contacts in 10 groups: E's count reads all 300,000 memberships, 0.23 s a group, twice. One grouped read of the memberships is 0.09 s for all (0.43 s joined to contacts). No index needed.

## What is asked of the architect?
- `email_recipients` KEY (`email_campaign_id`, `complete`) for N. EXPLAIN now: `ref` on `email_campaign_id`, 19,998 rows, the row read for `complete`. 60 campaigns of 10,000: one campaign 15 to 2.5 ms, 20 grouped 382 to 84 ms.
- `pg_db_keeping()` (PR 20835) around the drawing of `visitors.php`: 92 of 258 queries repeat word for word. B's reads repeat too, but the set read gains more. It does not help A: `db_q()` is not kept.
