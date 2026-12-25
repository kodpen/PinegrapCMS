---
name: affiliate-application-waiting
description: An affiliate application waiting for approval: the form says it was received, its button changes the application, the stored code stays in the box, an unchanged send mails nobody
module: widgets_affiliate_sign_up
---

## What does an applicant who waits for approval see on the affiliate sign-up form?
- The line "We received your application. We will write to you when it is approved." above the form, the stored code in its box, and a button that says the application is changed.
- Before, the form stood as if nothing had been sent, with the code box empty.

## Who counts as waiting?
- `pg_aff_is_waiting($contact)` (`includes/fn/widgets_affiliate_sign_up.php`): an affiliate name and a code, not approved, and the code has earned nothing. The widget and the classic screen (`get_affiliate_sign_up_form_screen_content.php`) ask it; the button reads "Update application" there, over the page's own label. An approved affiliate's form is as it was.
- Left open: an affiliate switched off before the code earned anything reads as waiting; the contact holds nothing that tells the two apart.

## What does a second send do?
- Nothing changed (`pg_aff_same_application()`, box by box): it is stored, neither the confirmation nor the staff's request is mailed, and the widget shows the same line. Anything changed: both are mailed, as at the first send.
- An empty code box keeps the stored code (`pg_aff_kept_code()`); another code replaces it while the application waits.
- A refused send shows its errors alone, without the line.

## Why did the classic form not send without a website?
- Its website box, a URL box, opened with "http://" and the browser refuses a bare scheme. It opens empty now, like the widget's (`pg_aff_website_box()`).
