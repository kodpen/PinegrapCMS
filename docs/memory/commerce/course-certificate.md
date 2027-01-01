---
name: course-certificate
description: The course certificate (certificate.php): the member's printable page, the public code check and its rate, refusals in order, and the course.completed event for webhooks and flows (#10487)
module: course_certificate
---

## What does certificate.php show?
- `?course=<id>`: the signed-in member's certificate of a completed course with "Certificate" on: the site's logo (`ORGANIZATION_LOGO`), the firm's name of the completion day (`platform/company-name-applied-told.md`), the member (contact name, else username), the course, the day of the completion row, the code and a QR of the check's address (`pg_qr_svg_data_uri()`).
- "Print or save as PDF" prints it; `assets/css/certificate.css` makes it one landscape page, A4 or Letter by the country (`pg_paper_size()`). No PDF is made on the server.
- The member reaches it from the "Course progress" block: `pg_course_member_view()` gives `certificate` (the address, '' before the completion row or without "Certificate") and `pg_course.js` adds the "Certificate" link after the progress line. A classroom without a course block shows that block by itself (`designer/course-plain-pages.md`).
- `?code=<code>` (or the form): the public check, showing name, course, day and code for a code that matches; else "No certificate has this code." Of an owner whose account is gone: `core/privacy-rule-course-certificate.md`.

## Why was the print button white on a pale page?
- The sheet read `--bs-primary` and `--bs-font-monospace`, names of Bootstrap 5, and the page loads Bootstrap 6 alone (`--bs-primary-bg`, `--bs-font-mono`), so the fill fell away (#23244, #23190). `tests/standalone_css_tokens_test.php` holds every `--bs-*` name of the sheet against the Bootstrap 6 file.

## In which order is a certificate refused?
- `pg_course_certificate_refusal()`, pure: switch off or tables missing 404 `off`; a visitor 401 `sign_in` (sent to `registration_entrance.php` and back); no course 404 `course`; "Certificate" off 404 `certificate`; no completion row 403 `not_complete`.

## When does a code match?
- `pg_course_certificate_matches()`, pure: the code's signature holds (`pg_course_certificate_parse()`, `ENCRYPTION_KEY`), its course exists with "Certificate" on, and the member's completion of that very course has the code's moment. A code made for another course, a reset completion (Reset progress) or one written again later does not match. Nothing is stored for a code.

## How is the check limited?
- `pg_course_throttled('check')` per address before any code is read: 20 per 10 minutes, counter `course_check` (`pg_course_rate()` holds all three course rates). Over it 429 and a `rate-course` log line for `certificate.php`. `pg_course_check_refusal()` orders it: off, rate, removed (410), invalid.

## What is course.completed?
- Announced by `pg_course_complete()` only when it wrote the completion row, so once per member and course (again after Reset progress). It runs after a press and from the member's view when every counted lesson is done but the row is missing (#13870). Data: `id`, `name` (course), `user_id`, `contact_id` (null for none), `completed_at` (UTC ISO 8601).
- Webhooks: `api_webhook_core_events()`, fields in `api_webhook_event_payloads_site()`, area "Courses" in `api_app_event_area()`.
- Flows: `pg_event_workspace_events()`, `ws_events_catalog()` once `pg_course_ready()` (record the member's contact, right `contacts`), `ws_flow_event_outputs()`, the Customers area of `ws_flow_quick_areas()`, a parity line.

## Tests?
- `tests/course_certificate_test.php`: each refusal, a code of another course, a changed code, a reset completion, the check's rate before the code, the event's places.
