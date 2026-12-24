---
name: guest-page-language
description: The language and direction of a page only an outsider opens by a mailed link: pg_guest_page_language(), what it writes for staff, where the pages are listed
module: lang
---

## Which language does a page opened by a mailed link draw in?
- A page that only somebody outside the panel opens draws in the language of its address (`pg_lang`) where it has one, otherwise in the site's source language, as the mail that carried the link does ([[reader-language]]). Before, it drew in the panel's language: a German mail opened a Turkish page.
- `pg_guest_page_language()` (`includes/fn/lang.php`) decides it; the page calls it right after `init.php`, before its first `lang()`. Messages, month names, numbers and the strings handed to the page's script follow.

## What does the page write for the staff?
- The bell, the trail, a mail to staff, a Workspace post: `pg_staff_lang()` or `pg_log_lang()` round the text, as everywhere. Both give the panel's language back inside such a page.

## What do `lang` and `dir` on `<html>` follow?
- The same choice: `pg_guest_page_html_attrs()` writes both, `dir="rtl"` for Arabic, Persian and Hebrew.

## Where is the list of these pages?
- `tests/guest_page_language_test.php` names every page of this kind, every page that is not one with its reason, and what is still to do. A new script that is opened by a token fails the test until it is on one of the lists.
