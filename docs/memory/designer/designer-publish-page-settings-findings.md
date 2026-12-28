---
name: designer-publish-page-settings-findings
description: The Publish check's findings about the page itself: how an empty browser title is judged before the first save, and the Page Settings tab and field "Show me" opens
---

## How is a page not saved yet judged?
- The SEO and accessibility checks need the saved page (`seo: null`), but its title is known: `read()` takes it as `page: { title }` and an empty one gives the same finding as the server's (`seo:title_present::0`, blocking), so the first publish and the next say the same. Before (#20913) the first publish passed and the next one was blocked.
- `title_present` is of the concept `page_title` and kept over `title_tag_missing` and `a11y_page_title`: one finding, one id. Its text is the sheet's own ("The browser title is empty."), never the server's label.

## Where does "Show me" lead for a finding of the page?
- `settingsPlace(code)` (`assets/js/pg_publish_findings.js`) gives `{ pane, field }` from one table (`SETTINGS`): the title, description, indexing, canonical and structured data fields are on "Search Engines", the keywords and the name on "Page"; a code without a field opens "Page". The field is scrolled into view and focused.
- `_sdOpenSettingsPane()` focuses the field once the window is shown (a code editor's or a token box's own input through `_sdSettingsFieldFocus()`) and scrolls the tab row to the open tab, which was out of view at 390 px.

Tests: `tests/designer_publish_findings_test.php`, `tests/designer_publish_check_test.php`.

Related: docs/memory/designer/designer-publish-findings.md, docs/memory/designer/designer-publish-show-me-card.md
