---
name: course-classroom-page-choice
description: Which pages the "Classroom page" list of Edit Course offers: the private folder's pages without those an e-mail is drawn from; a chosen one stays
module: courses_admin
---

## Which pages does "Classroom page" offer?
- The pages right in the chosen private folder, as the lessons' lists do, without the pages an e-mail is drawn from: a member sent there would read the text of a mail.
- A page already chosen stays chosen and shown, whatever it is. The lessons' lists still offer every page of the folder.

## How is an e-mail page known?
- No column says that a page is an e-mail. `pg_course_mail_page_ids()` (`includes/fn/courses_admin.php`) takes the pages others name as their e-mail page: forms, order pages, products, comments, the site's settings, campaigns, and a widget's setting that ends in `_email_page_id`.
- An e-mail page nothing names yet is still offered.

Test: `tests/course_classroom_page_test.php`.

Related: docs/memory/commerce/course-screen.md
