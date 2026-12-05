---
name: design-template-cityhall-tests
description: The tests of the City Hall template (pinegrap-cityhall): which file checks what, and the shared lists it sits in
---

## Which tests cover it?
- `design_template_cityhall_test.php` (data, shared parts, `_test_cy_page_keys()`) and `…_public_`, `…_notices_`, `…_requests_`, `…_standard_`, `…_account_test.php`; `…_assembly_test.php`: settings, pages in order, widgets placed once, placeholders, contact search sections, `pcy-` rules, comment threads and reply e-mail card, samples, a page per service area.
- In the shared lists of the collection-form (`blog_new`, `event_new`, `notice_new`, `place_entry`, `staff_entry`), account-email, submitter-name, consent-privacy (`cy-rq-consent`, `cy-mt-consent`) and faded-text tests; the url-params test reads every template.

Related: docs/memory/designer/design-template-cityhall.md
