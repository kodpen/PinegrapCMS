---
name: bug-hunt-areas-screen-file-manager
description: Hunt of screen-file-manager (bug-hunt-areas-13, 2026-12-08): the File Manager list, tree drawer, bin, Filters, longest name, phone; what it fixed, what read clean
---

## What was the area?
- `screen-file-manager` of `bug-hunt-areas-13.md`: the File Manager's list in `view_folders.php`, the tree in the phone's drawer, the Recycle Bin, "Filters", the longest name. Not the file window (`bug-hunt-areas-screen-document-head-files.md`).
- Opened on a sandbox at 1,440 and 390 px, light and dark: the top folder, a folder of 96 design files, a 100-character folder name, a 100-character file name and page name, grid and list, two and three filters on, a search that finds nothing, the bin full and emptied, the Files view with its scope menu, the drawer's tree, the item menu and the details sheet on a phone.

## What did it fix? (PR #14320)
- On a phone the location bar showed the open folder's name cut at its start ("m Sayfalar ve Dosyalar") with "..." scrolled out of sight. The name now gives way last, cut at its end, its whole text in the tooltip (`ui/explorer-narrow-screens.md`).
- "Empty Recycle Bin" stayed live in an empty bin and did nothing when pressed (the store's bin asked to remove nothing). It is off while the bin's count is 0.
- An emptied files' bin said "This folder is a bit quiet." under a red folder. It now shows the bin's icon and "Nothing here. Deleted folders, pages and files wait here before they are removed for good."
- On a phone the Filters and Recycle Bin counts were cut at their top (the bin's at its right too), and the tools row scrolled by the count's few pixels. They sit in their button's corner below 768 px.
- In the Files, Pictures and Pages views the list's Folder column put its icon on a line of its own, so every row stood twice as tall. The icon is inside the clipped name now.

## What read clean?
- No PHP notice or console error from the screen itself; the "unload is not allowed" error at 1,440 px comes from the site's own jQuery inside the preview pane, outside this screen.
- Filters: the menu, its counts, the chips line, "Nothing here matches the filters.", Clear filters; the search's own empty note. The drawer's tree on a phone: a tap opens the folder and the drawer makes way. The delete window's typed word, the bin's restore menu, the details sheet.

## What was left?
- Emptying the bin still asks with the browser's own box (`ui/explorer-bin-confirm-word.md`); the item menu on a touch phone still names "(Space)" and "(F2)".

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-13.md, docs/memory/ui/explorer-narrow-screens.md
