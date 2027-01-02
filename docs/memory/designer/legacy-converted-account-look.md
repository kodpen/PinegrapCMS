---
name: legacy-converted-account-look
description: How a page converted from the classic set password, change password or e-mail preferences type keeps the classic look: password rules, the note above locked boxes, the mailing list rows; what differed
module: converted_page, layout_convert
---

## What keeps the three pages as the classic ones? (#24381)
- Password rules (set and change password): `_pg_acct_password_rules($kind, $mode)` prints them in the page's own text where `pg_converted_page()` tells a converted page; on a page built in the designer they stay small and pale. Before, a converted page had them small too: 3,400 to 4,700 px.
- E-mail preferences, account not confirmed: the note with "Confirm my address" stands above the form in the classic look; on a built page it stays inside the form, above the opt-in box. Before, the page was 20 px shorter than classic.
- E-mail preferences, the mailing lists: the name and the description are bare words in the classic layout, and the conversion puts each in a `span`. `_pg_lc_text_level()` gives those two `vertical-align:baseline` (map key `text_level`): the Turkish starting site's theme has `i,span{vertical-align:middle}`, which drew them about 1 px lower and the phone page 3 px taller (signed in and by a good signed link alike).

## What was measured?
- 2027-01-02, both starting sites, 1,440 and 390 px, method of [[legacy-types-measured]]: set password with a good token, change password, e-mail preferences with a confirmed account, with one not confirmed, and by a good signed link signed out. All under the limit: at most about 1,100 px on every page but set password on the Turkish site (2,282 and 1,580).
- That page stays 1 px taller: its footer's region, not the widget ([[legacy-move-own-changes]], bare text beside an element).

## Which pages share the password rules?
- Set password and change password only. The sign-up and membership widgets print their rules by their own code, which was not changed.

Tests: `tests/converted_page_outside_flow_test.php`, `tests/account_forms_layout_test.php`.

Related: docs/memory/designer/legacy-converted-outside-flow.md, docs/memory/designer/legacy-types-causes.md
