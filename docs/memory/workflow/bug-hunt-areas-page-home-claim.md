---
name: bug-hunt-areas-page-home-claim
description: Bug hunt of making a page the home page (page_home.php, Edit Page, designer save, template apply): one-statement claim, no draft or binned home page; what read clean
module: page_home
---

# Bug hunt: making a page the site's home page

## What was read?

`includes/fn/page_home.php`, its callers in `edit_page.php`,
`pg_designer_save_page()` and the template apply in `includes/fn/designer.php`,
the root query in `get_page.php`, `pg_recycle_drop_home()`, the draft plan
(`pg_designer_page_draft_plan()`), `tests/page_home_test.php`.

## What was fixed? (#14653)

- Two pages saved as home at the same moment: each claim cleared the other,
  the site root answered "The home page cannot be found.". The claim is now
  one statement that sets the page and clears the rest.
- Edit Page on a page in the recycle bin (its folder stays the bin) with "Set
  As Homepage" on: the live home page lost the flag, the root found none.
- Edit Page on a draft with the switch on: the draft became the home page and
  the root sent every visitor to the sign-in page, against the rule that the
  home page stays on the site (`designer/page-drafts.md`).
- Both refused by `pg_page_home_claimable()`: Edit Page saves without the
  flag and warns; the claim itself drops the flag of such a page, which also
  covers the designer, the API and a scheduled draft.

## What read clean?

- The value: always `yes` or `no` (`pg_page_home_value()`).
- Role gate: only staff (role < 3) set the flag; others keep the stored one.
- The old home page after a claim: only its flag changes; its address becomes
  `/name` again, its name is listed in the notice ("No longer the home page").
- A manager may take the flag from a page in a folder they cannot edit: the
  site has one home page, so the claim is site-wide by design.
- Sending the home page to the bin clears its flag and says so.

## What was left?

- `style_designer.src.js` is held by open PRs; its home switch was not read.
