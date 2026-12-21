---
name: explorer-restore-home-offer
description: A binned home page: the mark its bin record keeps, the restore's "Make it the home page again" offer, the folder named when a restored folder gets "[1]" (#17174)
---

## Does a restored page get the home flag back?
- Not by itself. A page entering the bin loses `page_home` (`pg_recycle_drop_home()`); the restore leaves it an ordinary page. The File Manager's restore answer says "anasayfa was the home page; the home page now is ana-sayfa." and the toast has "Make it the home page again". Only that press moves the flag (`explorer_make_home`, `pg_explorer_handle_make_home()` → `pg_page_home_claim()`).
- Symptom before (#17174): after undoing a design swap (old design restored, new one taken off the site) the root kept the other design's home page and nothing said so or offered the old one back.

## Where is the mark kept?
- `pg_recycle_drop_home()` notes the pages it clears (`pg_recycle_home_pending()`); the code that writes the bin record calls `pg_recycle_keep_home_mark($kind, $id)` right after its INSERT, which adds `{"was_home":[ids]}` to `recycle_bin.item_data` (`pg_recycle_home_mark_data()`). A folder's record keeps the home page found inside it.
- Callers: the File Manager's delete (`handle_recycle.php`), `pg_recycle_page()`, a design's delete (`pg_designer_delete_design()` loop in `fn/designer.php`), the External API page delete, the Workspace page delete. A new way into the bin calls it too.
- Needs the `item_data` column (2026.4.10, `pg_recycle_style_ready()`); before that nothing is kept and the restore reads no column it lacks.

## Who is offered it?
- Roles below User (3), as Edit Page's home switch. `pg_explorer_pick_home_offer()`: the first marked page out of the bin and the Drafts folder that is not the home page now; none when it already is. `explorer_make_home` checks role, folder edit access and `pg_page_home_claimable()` again, writes an audit row and an activity line, and clears the page cache (`page_cache.php` dirty list).

## What does a folder renamed to "[1]" on restore say?
- Which folder holds its name: "The name public is held by the folder pinegrap_hello / public." (`pg_explorer_name_holder()`, path below the root from the whole folder table).
- An archived holder (itself or a parent) is called archived; one the File Manager does not show the person (a direct message's folder, no edit access) says "which you cannot open in the File Manager". The answer's `name_holders` carries id, path, archived, visible; the toast offers "Open the folder holding the name" for a visible one when there is no home offer.
- Folder names are unique over every `folder` row (`get_unique_name()`), so an archived or hidden folder takes a name the person cannot see in the listing.

## What does "Take off the site" say about the home page?
- The Page Design Studio home's design_publish answer names it: "The home page ana-sayfa stays on the site and the site root still opens it." (`pg_designer_home_stays_note()`). It does not offer another design's page: nothing records that a page was the home page once it is out of the bin.

## How is the notice laid out?
- The restore's notice passes `stacked` to the screen's `toast()`: class `explorer-toast-stacked` puts the button under the text (`view_folders.php` style). The shared `pgToast` keeps the button beside the text, which left a long restore answer a column a few words wide.

Tests: `tests/recycle_restore_home_test.php`.
