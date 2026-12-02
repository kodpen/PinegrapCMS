---
name: bug-hunt-areas-blog-writing
description: Bug hunt of the blog writing path (2026-12-02): Write a post, the blog form, posts with a cover, the templates' blog pages, the schema type; one fault fixed, what read clean
---

## What is the area?
- The "Write a post" shortcut and the blog form (`includes/fn/blog_form.php`), writing, editing and publishing a post with its cover image, the design templates' `blog`, `blog_post`, `blog_new` and `home_posts` pages, the record page's schema.org type (`platform/record-page-schema-type.md`). The feeds were hunted in `bug-hunt-areas-blog-feeds.md`.

## What was fixed? ("[iş] Bug hunt — blog writing path")
- A template published from the editor's Choose a Template recorded no blog form, so "Write a post" opened the starter's BLOG form (or was left out). Now the template's `blog_new` form is recorded when Publish creates it (`ui/write-a-post-blog-form.md`).

## What was read clean?
- Every template's blog widgets, checked by a sweep over all 56: the blog form has a title field with the title role, a cover input taking `image/*` with `_cf.kind = image`, the share image field is a field of the form, sample record keys are fields, the list, post and home widgets bind only form fields or known system values, search fields are form fields, the detail page is `blog_post`.
- On a sandbox (Bakery, then Cafe, published from the editor; 1440 and 390 px, light and dark): the blog list, a post, the site's new post form, Add Submitted Form opened by the shortcut, Edit Submitted Form from the post's Edit button. A post written with a cover shows it on the list, the post and in its JSON-LD; a post without one drops the picture frame; editing a post without a new file keeps its cover.
- A title with markup and quotes is escaped once in the title, og:title, the heading and the JSON-LD.
- Schema type BlogPosting, Article, NewsArticle write their type; `none` writes no record block and no breadcrumb.

## What was left?
- Outside the area: at 390 px the signed-in site toolbar (edit, score and arrow buttons, top right) covers the end of the announcement bar's text on every page.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/write-a-post-blog-form.md
