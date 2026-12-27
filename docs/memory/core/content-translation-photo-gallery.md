---
name: content-translation-photo-gallery
description: Album names and photo descriptions of a Photo Gallery in the site translation: which folders and files enter, where they are drawn, which saves open a job
module: translate, widgets_photo_gallery
---

## Which texts of a gallery are translated?
- An album's name (the folder's name, owner type `gallery_album`) and a photo's description (`gallery_photo`), group `gallery` ("Photo Gallery") on the Translations screen; `includes/translate/photo_gallery.php`. No schema step: `translation_uses.owner_type` is a VARCHAR(32).
- A file name never is: a photo without a description keeps the stem of its name (`pg_gal_photo_alt()`).
- Before #21829 (issue #21823) neither was read, so a visitor in another language met them in the site's own.

## Which folders enter the scan?
- The top of each gallery on a translatable page (`pg_tr_translatable_pages()`) and every folder below it: the widget's folder setting (else its page's folder), placed on the page or in a component it shows; a `photo gallery` page type's own folder. No other folder of the File Manager.
- `pg_tr_gallery_folder_open()`: only a folder some visitor can be let into. Public, guest, registration and membership are; a private one only while a basic user (role 3) holds an unexpired right on it or a folder above it. The Recycle Bin never is.
- A private folder in the Workspace's or the notes' folder never enters, right or not: conversations give such rights, and their names would go to an engine.
- A top no visitor can open brings nothing; an open folder below a closed one enters, as `?folder_id=` opens it.
- Photos: the widget's conditions (`pg_gal_photo_sql()`) with a description, 1,000 a read by id, so the reads grow by one a thousand described photos.

## When does a use leave?
- `pg_tr_gallery_prune()`, with the other prunes of a whole scan: deleted, binned, moved out, closed, or the gallery taken off its page. Folders that could not be read (an empty tree) change nothing.

## Where are they drawn?
- The pass over the finished page translates a text that stands alone. A layout file and the widget get them translated first (`pg_gal_rows_in_language()`), as a design may join them to words of its own; one read of the language's map for all rows.
- The pass took a file name's stem for a text when an album had the same name: such a picture gets `translate="no"` (`pg_gal_photo_alt_mark()`), in the widget and the system layout. A layout file writes its own alt.
- A page shows only what the visitor may view: the pass swaps texts on the page and adds none.

## Which saves open a job?
- Album: a folder created or renamed in the File Manager, by the API or by the Workspace's assistant. Photo: the file window (description or folder changed), an upload with a description, the API's file update, a Workspace canvas or drawn picture saved with a description.
- One no gallery shows is read and keeps no use, so any folder or file may ask.
- Bulk edit, moves, imports and copies open none: the next update reads them.

## Where is it tested?
- `tests/translate_photo_gallery_test.php`.

Related: docs/memory/core/content-translation-named-rows.md, docs/memory/core/content-translation-owner-save-jobs.md, docs/memory/designer/photo-gallery-widget.md
