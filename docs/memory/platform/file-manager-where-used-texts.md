---
name: file-manager-where-used-texts
description: Which text columns a file's "Where used" searches for a link to the file (order receipt message, form messages, login regions, menu items, short links, settings texts), and which are left out
---

## Which texts of which tables are searched?
- One list, `pg_explorer_file_usage_text_columns()` in `includes/explorer/handle_file_usage.php`: table => columns. A new column that can hold a link is added there and in the test that names them all, a new table in `pg_explorer_usage_text_sources()` too. A page's search reads the same (`file-manager-page-where-used-places.md`).
- Products: descriptions, details, Order Receipt Message, Out of Stock Message, Add Comment Message, the gift card e-mail's body, the code. Product groups: `full_description`, details, code. Before (#19430) a file linked only in the receipt message read as not used, and groups were asked for a `description` column they do not have, so their full description was never searched.
- Calendar events: also the notes and the message shown with no places left. Pages: also the system region's header and footer the page's own CSS and JavaScript, and the two comment messages. Offers: description and upsell message. Styles: also their meta tags.
- Form Fields (the information text), Login Regions (four texts), Campaign Profiles (body), Menu Items and Auto Dialogs (typed address), Themes (a background picture chosen in the theme designer).
- Page Settings: a custom form's e-mails, confirmation and return messages; the receipt e-mail's header and footer of Express Order and Order Preview pages; the layouts, header and footer of form list and form item views. A page is listed once.
- Short Links (named `/name`): by file id when the destination is a file, by address when it is a URL; the columns of another destination may hold an old value and are not read.
- Settings: Panel CSS, the two shop messages, the opt-in label, the two checkout documents, the cookie policy address, the site-wide JSON-LD, the additional sitemap, robots and llms texts, and from `config_text` the consent sentence and the booking texts, by LIKE; the picture settings stay matched whole.

## Which are left out, and why?
- Copies and history (page and record revisions, the Recycle Bin, stored order documents, the search index, design templates): the file is not shown from there.
- Translations: a translated text carries the file of its source text, which is searched.
- PHP hook code, and notes only the staff read.
- Workspace texts: read by file id (`workspace/workspace-file-where-used.md`).

## When does a hit link?
- By the edit screen's own check, as in `file-manager-where-used.md`: a page's fields and settings by its folder, a product's fields by the commerce right, menu items by the menus a role-3 user may edit, campaign profiles for role < 3 or, with the e-mail right, one's own, login regions and themes (the CSS editor, never the theme designer) role <= 1, short links and auto dialogs role <= 2.

## Where are the tests?
- `tests/file_usage_text_columns_test.php`: the list, each column checked against the install schema, and what the handler asks and answers.
