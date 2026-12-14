---
name: file-screens-removal-upload
description: Plan file-screens-removal, read on development 2026-12-14: Upload File (add_file.php) is the upload door of other screens and the cloud picker's only place; where both go
---

## Upload File (`add_file.php`): what does it do besides its own screen?
- It is the upload door of other screens: `product_builder.js` and `pg_pics_menu.js` post to `add_file.php?jsonreturn=true` (`image_profile`, `pg_upload_image_profile()`), and read its answer tile by tile, also for a body over `post_max_size`.
- The cloud picker lives only here: `cloud_file_picker.js` posts `cloud_action` / `cloud_provider`, and Connect returns to `add_file.php?picker_connect=1` (`includes/fn/cloud_file_picker.php`).
- FS5 gives the product screens and the Pictures card an action of the panel handler that stores through the same function and answers with the same fields and sentences (`tests/add_file_image_profile_test.php`, `tests/upload_refusal_answers_test.php`).
- FS6 draws the cloud buttons in the File Manager's Upload window (`#upload_modal`), in the row of "Choose files", as buttons of that row's look: "Pick from …" for each connected kind, "Connect your …" for each that can be connected, nothing on a site with neither; the status line under the row. Connect returns to the File Manager with the window open.
- FS6 also moves the dashboard's Upload file (`includes/dashboard/v2/figures.php`) and the panel search's Add File (`includes/fn/panel_screens.php`) to `view_folders.php?view=files&upload=1`, which opens the Upload window.
