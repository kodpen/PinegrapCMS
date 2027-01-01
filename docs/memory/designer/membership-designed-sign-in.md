---
name: membership-designed-sign-in
description: A signed-out visitor of a members' page or a closed classic gallery album goes to the designed sign-in page (pg_sw_sign_in_url()), else to the classic screen; no membership means the refusal (#17784)
module: widgets_account, membership
---

## Where does a members' page send a signed-out visitor?
- `get_page.php`, `case 'membership'`, asks `pg_sw_sign_in_url()` as the private and registration cases do, with the classic type `membership entrance`. The designed sign-in page (a page carrying the login widget) gets the page as `send_to`.
- The classic `membership_entrance.php` stays the answer when the site has no designed sign-in page the visitor can open, and for a classic page while the site has a live classic membership entrance page.
- A page of a visual design goes to the designed sign-in page even when a classic entrance page is live: every new site has one among its sample pages.
- Whose sign-in page (`pg_sw_sign_in_url()`, private and registration pages too): one with the login widget in the design of the page asked for; else that design's own classic page of the type (a design moved from classic styles has one); else another design's page with the widget; else the classic screen. Before, only pages with the widget counted, and a moved design's visitors landed on the main design's page.
- A page of the type `login` converted to its widget is not such a page: it stays the site's login page, and the entrance pages keep their visitors ([[converted-sign-in-address]]).
- The classic screen draws one page of the type for the whole site (`pg_page_type_live_row()`), so it answers only when that is the design's own page; else the redirect names the page's own address with `send_to`.
- A page of the type, classic or converted, in a closed folder, the Drafts folder or the Recycle Bin does not count (`_pg_sw_open_classic_page()`).

## Which symptom did it fix?
- Online Courses, Members' library: the visitor landed on the sample site's classic entrance, with another header and English menu words, while "My courses" (a registration folder) opened the design's own sign-in page.

## Can it send the visitor round in a circle?
- No. Only a signed-out visitor is redirected; an account without a membership, or with an ended one, meets the 403 refusal.
- A sign-in page that lies in a members' folder itself does not count (`_pg_sw_open_widget_page_name()` keeps only pages the visitor can open), so the classic screen answers.

## What does the classic entrance have that the sign-in page may not?
- The member id form: a member on the club's list opens an account with the member id and surname. A designed sign-in page offers it only when it links to a page with the Membership widget; `membership_entrance.php` still answers at its own address.

## What about the classic photo gallery page?
- `get_photo_gallery.php` (both layouts): an album in a private, registration or membership folder sends its visitor the same way, and the classic screen keeps the page's language (`pg_tr_script_url()`). The guest case stays on `registration_entrance.php?allow_guest=true`, which offers going on as a guest.

## Which other places of a designed page ask the design's sign-in page first?
- A form view directory whose lists are all closed to the visitor (`get_form_view_directory_screen_content.php`), and a page's own comment form ([[sign-in-page-recycle-bin]]) (#23081).
- The "Log in" link of the Registration, Membership and Forgot password widgets with no sign-in page chosen: `_pg_acct_page_url($login_page_id, 'login')`, so the page with the Login widget, then the classic page. Before, the sample site's `/user-login` came first.
- A link with `allow_guest=true` stays on `registration_entrance.php`: a designed sign-in page has no "go on as a guest".

Tests: `tests/designed_page_guest_sign_in_test.php`, `tests/membership_designed_sign_in_test.php`, `tests/sign_in_page_of_own_design_test.php`.

Related: docs/memory/designer/member-widgets-handlers-and-forms.md, docs/memory/core/translation-sign-in-redirects.md
