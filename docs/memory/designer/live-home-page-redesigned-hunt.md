---
name: live-home-page-redesigned-hunt
description: Bug hunt of the live home page's redesign (draft beside the live page, new version, experiment, night release, take-back): a draft's form and files on the live page, what was fixed, read clean, left
module: page_copy_parts, experiments_sheet, page_versions, page_bundles_screen
---

## Which walk was it?
- A busy site's home page is redesigned over two weeks: a copy or a new version as a draft, a colleague correcting the live page meanwhile, an experiment on part of the visitors, a release at night by the general job, the way back in the morning. Sandbox, real browser, as designer, colleague and visitor (2026-12-23).

## What does a live page get from a draft beside its layout?
- `pg_page_copy_onto_live($draft, $live, $user_id)` (`includes/fn/page_copy_parts.php`), called for each replacement a release bundle or a new version writes, and after "Publish the winner":
- The form. Fields and settings belong to a page, not to the form widget, so a form first added in the draft had none on the live page and a visitor's message was stored nowhere. A page without a form takes the draft's settings and form name; one with a form keeps its settings and gets the missing fields. No field is deleted; one the new design draws no more is kept, not required.
- The files. A stylesheet or script limited to some pages (`pages` in `style_custom_css` / `_js`) that names the draft names the live page too.
- Take it back: the page's own form asks for its fields again; what was sent in the new form stays.
- An experiment's start gives the live page the variant's form as well (`$beside`): both designs post to the live page. The page's own fields stay as they are, a field only the variant draws is not required.

## What else was fixed?
- A copy of a page opened without the stylesheets and scripts limited to the page: `duplicate_page()` names the copy beside it (`pg_page_copy_design_files()`), and the open editor does the same with its own list (`shareFiles()` in `style_designer_versions.js`), or its next save would write the old one back.
- "Publish the winner" wrote the variant over what a colleague had corrected on the live page since, without a word. The sheet and the results screen say it and the question names it; `replace` posts that change's time and the server refuses a later one (`pg_experiment_sheet_changed_at()`).
- An experiment starts or resumes only once a draft that needs approval is approved (`prototype-approval-hold.md`).
- A publish time saved on a bundle whose live page has already changed says that the bundle will be held (`pg_page_bundle_time_warning()`); the Bundles screen prints warnings now.

## What read clean?
- The release by the job: address, home flag, `/en/`, title and share title change together, the sitemap is drawn again; a page changed since holds the bundle with its reason.
- Take it back: layout, title and settings return, the name and the home flag stay.
- Experiment: the variant's body with the live page's title and address; its form's message is stored.

## Which issues were opened?
- #19196 a new version's style changes are live at Save (said on the screen, `designer-new-version-styles.md`); #19197 files of a served variant (fixed, `design-asset-records.md`); #19198 a design taken back (fixed, `release-bundle-try-again.md`); #19199 a planned release after a correction (fixed, `release-bundle-carried-over.md`).

## What was not tried?
- The page cache's stored copies of the home page: its form keeps the page out of the cache on the sandbox. The customer's comments on a preview link after the release; a link from another site to a section (`/#prices`) the new design no longer has: no screen promises to report it.

Related: docs/memory/designer/page-draft-to-live-hunt.md, docs/memory/designer/release-bundle.md, docs/memory/designer/page-experiments-sheet.md, docs/memory/designer/custom-form-sync.md
