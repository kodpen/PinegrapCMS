---
name: converted-sign-in-address
description: A login page converted to its widget leaves other pages' sign-in addresses alone: the site's page of the asked kind, classic or converted, comes before a converted login page (#24347)
module: widget_helpers
---

## Where does a closed page send a signed-out visitor after a conversion?
- To where it sent them before (`pg_sw_sign_in_url()`): a private page to the site's login page, a registration page to the registration entrance, a members' page to the membership entrance, with the same `send_to`.
- Still classic: the classic screen that draws it, as before, though the login page is converted.
- Converted to its widget: that page's own address (`_pg_sw_page_is_converted()`), so a private page goes to `/user-login` instead of `index.php`, which draws the same page.
- No page of the kind on the site: the converted login page stands in, else the classic screen.
- Architect (2027-01-01): the classic order counts; the designed login page stands in only where the site has no page of the asked kind.

## How is a converted page told from a page made in the editor?
- By its page type: a converted page keeps it (`login`, `registration entrance`, `membership entrance`), a page made in the editor is `standard`.
- So a `standard` page with the login widget is the design's sign-in page and answers all three kinds as before (`membership-designed-sign-in.md`), also beside the classic sample pages; a `standard` page with the Registration widget is a sign-up page and is never the answer.
- A page of the type `login` with the login widget, converted by the run or by hand, answers a registration or members' page only when the site has no such entrance page, in any design.

## Which symptom did it fix?
- After a bulk move that converts the login page, 27 pages (12 members', 15 registration) of the English starting site sent their visitor to `/user-login` instead of the entrance page. The run converts no type in 2026.11.0 (`legacy-types-measured.md`), so only a page converted by hand in the editor met it.

## What was tried?
- Both starting sites moved on a sandbox with the login kind let through (80 closed pages on the Turkish one, 79 on the English one): every registration and members' page to its classic address, one redirect, never a circle; the English one also with both entrance pages converted, and with none. An account without the right gets 403.

Tests: `tests/sign_in_page_of_own_design_test.php`.

Related: docs/memory/designer/membership-designed-sign-in.md, docs/memory/designer/legacy-types-measured.md
