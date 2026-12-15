---
name: folder-access-readers-hunt
description: Bug hunt of folder access types in the site readers other than get_page.php (2026-12-15): classic gallery albums, search page message, if tag; what read clean
module: widgets_photo_gallery
---

## What was the area?
- How the site's readers other than `get_page.php` apply a folder's access type, against `get_access_control_type()` and `pg_folder_view_access()` in `includes/authentication.php`: `get_photo_gallery.php`, `get_page_content.php`, `get_form_view_directory_screen_content.php`, `get_folder_view_screen_content.php`, `get_search_results.php`, `get_sitemap_info.php`, `get_file.php`, the llms.txt list, `seo_links.php`, `seo_structure.php`, `includes/explorer/short_links.php`.

## What did it fix?
- Classic photo gallery page: the album list (both layouts) asks `check_view_access()` per album, so it follows the rule pages and files follow. Its own copy read the account by `$_SESSION['sessionusername']` (stale after a rename, `core/member-account-by-session-id.md`) and warned on an account without a contact.
- An opened membership album (`?folder_id=`) reads `USER_MEMBER_ID` and `USER_EXPIRATION_DATE` through `pg_gal_membership_refusal()` (`includes/fn/widgets_photo_gallery.php`): `member_id`, `expired` or ''. A blank or zero date is lifetime, the last day counts, as `USER_MEMBER` and `get_file.php` read it.
- The legacy Search Results page's "Sorry, you do not have access to any of the content for this search." is now `lang()`.
- An `<if view-access>` tag without `folder-id` in page content warned "Undefined array key 1"; it now reads no id (edit mode shows its message).

## What read clean?
- Inheritance and the Recycle Bin: every reader asks `get_access_control_type()`; no site reader compares `folder_access_control_type` itself.
- Sitemap, llms.txt, SEO link checks, ActivityPub, product feeds, share cards: public only, archived and binned left out.
- Folder View page and widget, search (page and widget), Form View Directory: registration and guest folders are listed to everyone (`$always_grant_access_for_registration_and_guest`, LiveSite behaviour); the page itself then asks to sign in.
- `get_file.php`: same five cases as the page; membership by the loaded account.
- Photo Gallery widget: `pg_preview_as_view_access()` on the chosen folder, the album and each album listed.
- Short links in the File Manager show the public mark: they lead to a page or file that asks for itself.

## What was left?
- `get_page.php`'s membership case still reads the account by the session username (listed in `core/member-account-by-session-id.md`).
- Form View Directory: one private or membership list sends a signed-out visitor of the whole directory to sign in, though other lists are public; unchanged LiveSite behaviour.

Tests: `tests/folder_access_site_readers_test.php`, `tests/photo_gallery_classic_album_membership_test.php`.
