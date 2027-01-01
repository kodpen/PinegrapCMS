---
name: privacy-rule-course-certificate
description: A course certificate does not hold its owner back from a retention rule; the public check then answers 410 "issued, owner's record removed", told from the code alone
module: course_certificate
---

## Does a course certificate keep a person?
- Architect (2027-01-01): no. The Retention rules card says so in one sentence (#24282).

## What does the check of the code say after its owner is gone?
- 410, "This certificate was issued here. The record of its owner has been removed since, so nothing else can be shown." No name, course or day. Before: "No certificate has this code."
- Nothing is stored for it: the site signed the code (`pg_course_certificate_parse()`) and no account has its number (`pg_course_certificate_owner_removed()`). The same after an account was deleted by hand or by an erasure.
- A changed code, one of another site, and a completion that was reset while its member is still here stay 404 "No certificate has this code."

Tests: `tests/course_certificate_test.php`.

Related: docs/memory/commerce/course-certificate.md, docs/memory/core/privacy-still-running.md
