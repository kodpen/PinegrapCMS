---
name: assistant-reach-census-page
description: Census AR2, page: Edit Page parts no kind writes (address, folder and access, page type, style and layout, home page, canonical, comment texts) and their code
---

## What does the page kind already change?
- `page`: title, meta description, meta keywords, site search and its keywords, site map, noindex, and four comment switches (on, open, publish at once, sign-in). Its words are `page_text`, `translation` and the Studio (`designer/designer-assistant-overview.md`).

## What does the screen change that no kind does?
- Address (`page_name`): cleaned by `pg_page_form_clean_name()`; a rename goes through `pg_short_link_page_renamed()`, which keeps the old address as a redirect when the person ticks it.
- Folder (`page_folder`): `pg_page_form_folder_errors()`, then `pg_page_form_folder_write()`, which also keeps a draft's return folder in `page_drafts`. A page has no access of its own: it reads its folder's, so the folder is its access. The API's page update takes `folder_id` and keeps or narrows access (`api/api-folder-access-widening.md`); the kind does not.
- Page type (`page_type`): `pg_page_type_posted()` and `pg_page_type_user_may_set()`; its properties by `pg_page_type_properties_for_save()` and `pg_page_form_save_type_links()`; leaving a type drops its rows with `pg_page_type_change_drop()`; a custom form page keeps its type while it has submitted forms.
- Layout: `layout_type` (`pg_page_type_pane_layout_type()`), page style `page_style` and `mobile_style_id`, checked by `pg_page_form_style_errors()`.
- Home page (`page_home`): `pg_page_home_value()`, refused for a draft or a binned page (`pg_page_home_claimable()`), then `pg_page_home_claim()` takes it off the page that had it.
- Search engines beyond noindex: nofollow (`pg_page_form_index_flags()`, `pg_page_form_noindex_sql()`), `canonical_url`, `noarchive`, `max_snippet`.
- Comment texts and mails: `comments_label`, `comments_message`, `comments_rating`, the closed message, name choice, attachments, date shown, the staff mail (to, subject, conditional staff), the submitter's and watchers' mail page and subject, watchers managed by the submitter.

## How is it written?
- One `UPDATE page` inline in `edit_page.php`, after the `pg_page_form_*` checks; no function takes a field alone. Then the SEO mark and `pg_seo_recalculate()`, the AI field marks, `page_timestamp` and `page_user`, and the audit line.
- A draft, a page in the bin and a custom form with submitted forms each have their rule in that code; a new kind keeps them, or calls a function moved out of it.

Related: docs/memory/workspace/assistant-reach-census.md
