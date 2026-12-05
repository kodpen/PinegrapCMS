---
name: design-template-appstudio-support-email
description: Mobile App Developer template 1.2.0 (TR20): Support by E-mail page, My Account's e-mail requests, features forms and workspace
---

## What did 1.2.0 add?
- `features`: forms and workspace; Publish switches them on. A support box lives in Workspace › Mail, so without the Workspace no mail becomes a request.
- "Support by E-mail" (`support_email`, `/e-postayla-destek`, public, in `pinegrap-appstudio/support.php`): the header links the developer's address (`mailto:`), three step cards (write, get the number, follow and answer) rise in with `_fx` slide-up, stagger 120; "What your request's page shows" sits beside an account box that fades in and links My Account and the form.

## Where is it linked?
- Footer, For Users column, after "My Requests"; the support page's Quick Answers ("Write by e-mail instead"); the My Account block below.

## What does My Account show?
- Block "My e-mail requests" with the platform's `requests` section (`_bindings.section`), shown only with the flag `has_requests` (`workspace/support-request-page.md`), and a link to the page.

## What is left to the developer?
- The template makes no support box: the developer adds one in Workspace › Mail and gives its address on the site. The support form's requests stay form records (the form's "Support Request" switch needs a box, so it is not set).

## Tests?
- `test_appstudio_support_by_email_page` (support test) and `test_appstudio_account_email_requests` (account test).

Related: docs/memory/designer/design-template-appstudio.md, docs/memory/workspace/support-requests.md
