---
name: design-template-launch-support-email
description: Phone Launch Site template 2.1.0 (TR33): Support by E-mail page, My Account's e-mail requests, features forms and workspace
---

## What did 2.1.0 add?
- `features`: forms and workspace (and commerce since 2.2.0, [[design-template-launch-shop]]); Publish switches them on. A support box lives in Workspace › Mail, so without the Workspace no mail becomes a request.
- "Support by E-mail" (`support_email`, `/support-by-email`, public, in `pinegrap-launch/requests.php` after `support`): the page header links a sample address `support@example.com` (`mailto:`); three numbered steps (the template's `$step`, write, get the number, follow and answer) rise in with `_fx` slide-up, stagger 120, beside a box "What your request's page shows" that fades in; a tertiary band "All your requests in one place" fades in with My Account and "Use the form instead".
- Search sections `email-request` and `request-page`.
- `_fx` is written as a prop, not with `pages_public.php`'s `$fx`: the requests test loads `requests.php` without that file.

## Where is it linked?
- Footer, Support column, after "Repair and Support"; the My Account block below.

## What does My Account show?
- Block "My e-mail requests" after the support card, with the platform's `requests` section (`_bindings.section`), shown only with the flag `has_requests` (`workspace/support-request-page.md`), and a link to the page.

## What is left to the maker?
- The template makes no support box: the maker adds one in Workspace › Mail and writes its address on the page in place of the sample. The Repair and Support form's requests stay form records.

## Why is the support form's order number field `phone_order`?
- `order_number` is a field a record has of its own, which wins over the form's (`pg_sw_form_field_wins()`): the number the visitor typed was stored, and the request page and both e-mails printed nothing. A template's form field never takes a record's own name; the shared cause is issue #17751.

## Tests?
- `test_launch_support_by_email_page` (requests test) and `test_launch_account_email_requests` (account test); `test_launch_requests_field_names_are_not_the_records_own` (requests test).

Related: docs/memory/designer/design-template-launch.md, docs/memory/designer/design-template-appstudio-support-email.md, docs/memory/workspace/support-requests.md
