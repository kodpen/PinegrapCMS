---
name: page-no-design-sentence
description: A page without a page style is empty to visitors; whoever may edit it reads why on the page itself: who, which sentence and link, what else leaves a page blank, no cache
module: page_no_design
---

## What does an empty page say?
- Before, a page with no style of its own, none on its folder or above and no Page Design Studio layout was a blank page with only the editor toolbar, also to an administrator; only Edit Page said "Empty page".
- Now the page itself says "This page has no page style, so visitors see an empty page." with the link "Choose a page style" to Edit Page (its Folder and Style card).
- A basic user, who may choose no style, reads "Ask a manager or an administrator to choose one for the page or its folder." and gets no link. Edit Page tells a basic user the same, not "Choose a page style here".

## Who sees it?
- A person with the editor toolbar and edit access to the page's folder, on the page view. Not with `?edit=no` (the panel's previews), nor `?email=true`.
- Visitors, members, crawlers and staff without the right to that folder get the same answer as before (200 with an empty body, or the toolbar alone). The sentence is put in by `get_page.php`, never by `get_page_content()`, so the Site API, the search index and e-mails never hold it.

## What decides it?
- `includes/fn/page_no_design.php`, loaded by `require_once` from `get_page.php` (inside the toolbar's branch) and `includes/forms/page_form.php`, never by `functions.php`.
- The rule is `pg_page_form_design_missing()`, read for a stored page by `pg_page_design_missing_stored()`; Edit Page asks the same one. On the page the render must also have found no style (`STYLE_ID` is 0): a page with only a mobile style is drawn on a phone and says the sentence on a desktop.

## Is it cached?
- No: `Cache-Control: private, no-store`, `pg_page_cache_personal('page_no_design')`, and the page cache already refuses any answer with the toolbar.

## How is it drawn?
- The empty answer has no document, so `pg_page_no_design_html()` brings one (language, title, viewport, `color-scheme: light dark`). The colours are the button box's `--pg-sp-*` set in `seo.php`; dark is chosen by `#software_pinegrap_button_container.pg_seo_tb_dark ~ #software_page_no_design`, so the two stay siblings.

## What else leaves a page blank, and says nothing?
- A page or folder that names a style which is no longer there. The panel does not allow it (a style in use is not deleted); only rows written another way do.
- A custom style saved with an empty code box, which Edit Page Style accepts.
- A Page Design Studio page with nothing on its canvas: it has a document and shows nothing.
- The rule tells none of the three apart.

## What was left?
- On such a page the arrow that opens the toolbar does nothing outside edit mode: `frontend.src.js` is only put into a page with a head or body tag of its own (`get_page_content.php`), and the document comes after it.

Test: `tests/page_no_design_test.php`.

Related: docs/memory/ui/create-page-hunt.md, docs/memory/ui/site-button-box.md, docs/memory/platform/page-cache-gate.md
