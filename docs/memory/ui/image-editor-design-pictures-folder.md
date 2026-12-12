---
name: image-editor-design-pictures-folder
description: A .pptx opened as a design keeps its pictures in a folder named after the file inside the folder it opens into; found or made, access, refusals, the canvases stay beside the file
module: image_editor_design
---

## Where do a presentation's pictures go?
- Owner (2026-12-12): images open into a folder named after the file instead of beside it ("bunun yerine dosyanın adında bir klasör oluşup onun içine açılsın"). Before, they were file rows beside the .pptx.
- The `design_file` action with `pages` keeps them in a folder inside the folder it opens into: `Tan_and_Green_Minimalist_Elegant_Perfume_Website.pptx` gives `Tan_and_Green_Minimalist_Elegant_Perfume_Website`. The canvases or scenes made from the pages stay beside the file, as before.
- File names inside it are unchanged: "<file name> <page>.<ext>"; one part once per opening and 300 pictures an opening stay (`image-editor-design-file.md`).
- All three doors go through the action, so all follow it: File Manager's "Edit in Artifact Canvas", New image's "Open a design file", Import's "A design file (.pptx)". The API's canvas made from a design file (`includes/workspace/canvas_design.php`) still keeps them beside its file.

## How is the folder found or made?
- `pg_image_editor_design_pictures_folder_name()` (pure): the name without its last extension, control characters and runs of spaces one space, trimmed, cut to 100 characters (`pg_name_max_length()`), "Pictures" when empty.
- A child folder of that name (case aside) is used and no new one is made; failing that, a child named as `get_unique_name()` numbers it ("Name[1]"), since folder names are unique across the site and an earlier opening may have got that one.
- Otherwise `pg_image_editor_design_pictures_folder()` makes it as New folder does: no access type of its own, so it takes its parent's; `get_unique_name()`; logged "folder (…) was created".
- A design with no picture makes no folder.

## What is refused?
- The parent's edit right is checked before anything is read: "Access denied" (403), the File Manager's New folder sentence. A folder found that the person may not edit, or one in the Recycle Bin, is refused the same way.

## How is it tested?
- `tests/image_editor_design_test.php` (`test_image_editor_design_pictures_folder_name`): extension dropped, cleaning, the cut, the fallback, a folder found by name and by numbered copy. The database part was not run in a test.
