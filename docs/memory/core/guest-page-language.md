---
name: guest-page-language
description: The language and direction of a page only an outsider opens by a mailed link: pg_guest_page_language(), what it writes for staff, where the pages are listed
module: lang
---

## Which language does a page opened by a mailed link draw in?
- A page that only somebody outside the panel opens draws in the language of its address (`pg_lang`) where it has one, otherwise in the site's source language, as the mail that carried the link does ([[reader-language]]). Before, it drew in the panel's language: a German mail opened a Turkish page.
- `pg_guest_page_language()` (`includes/fn/lang.php`) decides it; the page calls it right after `init.php`, before its first `lang()`. Messages, month names, numbers and the strings handed to the page's script follow.

- Not held but defined (`FRONTEND_LANGUAGE`): a held language counts as a translated page (`pg_tr_active()`) and would rewrite addresses.
- A page opened with `pg_lang` keeps it: its form addresses and redirects go through `pg_tr_script_url()`.

## Which part of a page stays out of it?
- `view_email_campaign.php`: the campaign stays as it was written; only the page's own words (an e-mail that is gone) follow the site, and only with a recipient's code. Without one it is the staff's preview, in the panel's language.
- `erp_invoice.php`: the invoice is printed in the panel's language, as its stored copy is; only "not found" follows the site.
- `prototype.php`, `prototype_comment.php`: the staff viewer and a link for the team (`pg_proto_link_for_guest()`) stay in the panel's language; a design in the frame is drawn as on the site, only the notes round it are worded for the outsider.
- A page a signed-in customer opens from the site too (My Account, booking, tickets, support request) is not of this kind and does not call it.

## What does the page write for the staff?
- The bell, the trail, a mail to staff, a Workspace post: `pg_staff_lang()` or `pg_log_lang()` round the text, as everywhere. Both give the panel's language back inside such a page. A stored figure is a text too: the bell of a signed quote writes its amount inside `pg_staff_lang()`. They win over `pg_site_lang()` inside them: never put them round code that also mails an outsider.

## What do `lang` and `dir` on `<html>` follow?
- The same choice: `pg_guest_page_html_attrs()` writes both, `dir="rtl"` for Arabic, Persian and Hebrew.
- The percent sign follows it too: `erp_percent_text()` asks `pg_page_language()` ([[page-language-figures]]).
- A page drawn by `output_header_secure()` (jurors, an application's correction, feedback, launch summary, confirmation pages) gets its language there but no `dir` (#19767).

## Where is the list of these pages?
- `tests/guest_page_language_test.php` names every page of this kind, every page that is not one with its reason, and what is still to do. A new script that is opened by a token fails the test until it is on one of the lists.
- Nothing is left to do since #19748.
