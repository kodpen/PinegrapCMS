---
name: course-seller-hunt
description: Bug hunt of the seller's side of a course business (2026-12-28): sale, free place, two courses at once, refund, prolonging, "I paid but cannot get in"; six faults fixed, what was left
module: courses_admin, order_access_sale, order_access_account, access_ending_mails
---

## What did the hunt fix (#22977)?
- A student whose access had ended bought again as a guest with an unverified address: the order was not named as waiting for its account, as the ended row still stood there. The day the order sold decides now: `order-access-account.md`.
- An order of two courses with one refunded still printed that course's own receipt message ("Start here"): `order-access-after-sale.md`.
- "Purchased Access" listed a refunded product while another purchase kept the same folder open: `order-access-after-sale.md`.
- The learners list and its CSV did not say when a student's access ends, that it had ended or that it was taken away: `course-learners.md`.
- File Manager's folder access panel kept the badge of a view right inherited from a parent folder after its last day: `ui/explorer-access-drawers.md`.
- A subscriber to a parent folder was told that access to a course inside it ends: `access-ending-mails.md`.

## What was walked on a sandbox and read clean?
- The product's folder, days and "when paid" fields; Add User with a folder and an end date; prolonging a student on Edit User; a course priced 0; two pieces of one course (twice the days); a product that opens the parent folder of two courses.
- A file in the course's folder: opens for a buyer and for a place given by hand; an ended student reads the last day and the products to buy, one without access the same products; a visitor gets the sign-in form.
- In code: the timing and the claim of the "Access Ends Soon" mail, what a cancelled or refunded order takes back, the folder access panel's save, Import Users' rights, access a form gives.

## What was left?
- Buying one course while holding it through the two-course product (the parent folder): the new days count from today, not after the running end, as the running end is read on the product's own folder.
- What a refund takes back is read from the product as it is now, and a day staff moved is not told apart from a bought one (no reference to the order on `aclfolder`, #7204).
- A bundle refuses a component with private access, so two courses are sold as one product that opens their parent folder.
- Not tried: uploading a large video through the browser, and a payment service's own refund.

Related: docs/memory/commerce/product-access-grants-hunt.md, docs/memory/commerce/courses-admin-hunt.md, docs/memory/commerce/course-student-hunt-2.md
