---
name: record-pages-measured-steps
description: Steps RP1 to RP3 of plan record-pages-measured: content forms out of the reply counts, a visit landing on its record, records ranked among the pages by title
---

## Where is the plan?
- `record-pages-measured.md`. Its holder, the architect, marks lines `free`. RP4 to RP6: `record-pages-measured-steps-2.md`.

## Which steps?
- RP1 (M, `free`) A content form waits for no reply.
  - One pure rule says a form is content: the blog form (`pg_blog_form_page_id()`) or a form with the collection flag (`designer/collection-fields.md`).
  - `pg_submitted_form_list_unanswered_sql()` leaves content forms out, so its readers follow without a change of their own: the Next up card's Reply row, the Form submissions card's foot, the weekly digest, the "Not answered" filter.
  - Form submissions card: a content form's bar keeps its count, shows the quiet tag "Content" where another form shows the unanswered tag, and sorts after the forms that wait.
  - Submitted Forms narrowed to a content form: the "Not answered" filter is not offered. The unread count in the menu stays.
  - Test: the rule and the SQL with a blog form, a collection and a contact form. Screen check: the card and the list.

- RP2 (M, `free`) A visit lands on the record it opened.
  - When the request showed a public record, `update_visitor_page_data()` writes the record's own address as `landing_page_name` (the address its canonical link prints), in a form `pg_visitor_page_key()` keeps apart per record, also without pretty URLs.
  - The visitor journey's copy (`pg_lead_page_view()`) gets the same name. A record not found or denied lands on the drawing page as today.
  - `pg_record_visitor_page_view()` records the same name for the view, so views and visits of one record meet on one key.
  - Test: the name for a pretty address, for a `?r=` address, for the home page showing a record, for a record not found.

- RP3 (M, `free`) Records rank among the pages, by title. After RP2.
  - Visitors screen, "Most viewed pages": records join the list and rank by views with the pages; the separate "Form entries" list is removed.
  - A record's row: its title linked to its address, under it the form's name in the small muted line the look uses for a second line. The drawing page's own row is left out while its records are listed.
  - "Landing pages" and "Pages and Google": the same row for a record, with its visits, views, forms and Google figures joined on the key of RP2.
  - Dashboard "Most Visited" and the API's top content and `GET /reports/pages`: the same rows; fields are added (`title`, `record_id`, `form_name`), none removed.
  - Labels come from one read per list (`pg_visitor_label_content_rows()`); a deleted record shows its address.
  - Test: the merged order, the left-out drawing page, the label of a deleted record. Screen check: the three lists and the card.

Related: docs/memory/plans/record-pages-measured.md, docs/memory/plans/record-pages-measured-steps-2.md
