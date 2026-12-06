---
name: bug-hunt-areas-affiliate-sign-up-widget
description: Bug hunt of the Affiliate Sign Up Form system widget (2026-12-06): the two faults fixed, the signed-out visitor issue, what read clean
module: widgets_affiliate_sign_up
---

## What was the area?
- `includes/fn/widgets_affiliate_sign_up.php` (kind `affiliate_sign_up_form`), read against `affiliate_sign_up_form.php`, the classic screen (`get_affiliate_sign_up_form_screen_content.php`) and the starter tree in `style_designer.src.js`. Not repeated: what `bug-hunt-areas-affiliates-points.md` fixed (kept code, second mail) and PR #4998 (next page from the row).

## What did it fix? (PR titled "[iş] Bug hunt: Affiliate Sign Up Form widget")
- An applicant with no website could not send the form: the box opened with the classic "http://", the starter draws it as `type="url"`, and the browser refuses a bare scheme ("Please enter a URL.", checked in Chromium). Now `pg_aff_website_box()` opens it empty, a refused post included.
- The prefill looked the contact up by `$_SESSION['sessionusername']` (stale after a rename) and showed the operator's own address in a Preview as a signed-out visitor or in an e-mail body. Now the account of `pg_session_user_id()`, only for a signed-in viewer, the sample account in a Preview (`core/member-account-by-session-id.md`).

## What became an issue?
- #14132: a signed-out visitor on a designed page that is not of the classic type sees the whole form; Sign Up sends them to sign in and then to the classic screen, and what they typed is lost. The fix needs a signed-out block in the starter tree (`style_designer.src.js`), outside this file.

## What read clean?
- The page row: written only for the keys the widget has, 0 as "the page's own", a gone page not stored, no write in a background render.
- Terms box: dropped without a terms page, required with one, kept ticked after a refused post; the handler asks for it from the same row.
- Values after a refused post (from the liveform, the approved affiliate's kept code), the default country, state list and text box by country, the confirmation screen without a next page, the posted `pg_widget_id`.
- Left as it is: a cfg page id that is gone while the row names another live terms page would show no box while the handler asks for one; it needs a widget whose page was already gone when the page was first drawn (an imported tree), as each render writes a live page into the row.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/affiliate-sign-up-widget.md
