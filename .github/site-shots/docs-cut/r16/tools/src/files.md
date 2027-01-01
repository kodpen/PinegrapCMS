@@text
Click **Files** in the left menu to open the File Manager on its list of every file you have access to, whatever folder it is in. The same view is the **Files** entry at the top of the File Manager's sidebar. ==> Open **File Manager** in the main menu and choose **Files** at the top of its panel. You get one list of every file you have access to, whatever folder it is in.
@@text
The left menu's **Files** entry also offers **Pictures**, **Upload Files or Folders** (opens the view with the upload window ready) and **Create File**. ==> **Pictures** and **Artifacts** stand under **Files** in the same panel; see [Pictures](/files#photos) and [Artifacts](/files#artifacts).
The same right-click menu also offers **Optimize all**, **Resize all … and optimize** and **Convert all to WebP** for a selection of pictures. ==> The same right-click menu also offers **Optimize all**, **Resize all to … pixels and optimize** and **Prepare WebP for all** for a selection of pictures.
The **Pictures** view (in the left menu under **Files**, and in the File Manager's sidebar) lists ==> The **Pictures** view, under **Files** in the File Manager's panel, lists
@@part-replace files-actions
### Working with a file {#files-actions}

Right-click a file, or select it and use the bar under the list, for:

| Action | What it does |
| --- | --- |
| **Open in new tab** | Opens the file's address on the site. |
| **Quick look** | Shows a picture, video, sound or PDF full screen (`Space`); the arrow keys step through the listing. |
| **Edit** | Opens the file window; see [Edit File](/files#edit-file). Double-clicking does the same. |
| **Open containing folder** | Leaves the Files view and opens the file's folder. |
| **Where is it used?** | Searches the site for references to the file in pages, page regions, common and dynamic regions, styles, shared components, products, product groups, ads, and settings such as the default share image, organization logo and application icon, and lists them in the preview panel. Check this before you rename, move or delete a file. |
| **Download** | Saves the file to your computer, always the original. |
| **Send to a channel** | Posts a copy to a Workspace channel you may write in, with a few words of your own if you like. The original stays where it is. |
| **Copy address** | **Full address** (with the domain), **Site path** (the address without the domain, which keeps working if the site moves to another domain) or **As HTML** (an `<img>` tag with the picture's size and description for a picture, a link for other files). With several files selected, one line per file is copied. |
| **Mark as Design File** / **Remove Design File mark** | Administrators and Designers only. Design files are the theme's own assets (stylesheets, scripts, layout pictures): everyone sees them, only Designers and Administrators may change or delete them, which protects the site's design from accidental changes. |
| Picture tools | **Edit in Artifact Canvas**, **Export settings…**, **Optimize this image**, **Resize to … pixels and optimize** and **Prepare WebP**; see [Editing pictures](/files#image-editor) and [Optimizing images](/files#optimize-images). |
| **Cut**, **Copy**, **Move to...**, **Copy to...**, **Rename**, **Duplicate**, **Delete** | As for any item in the File Manager; see [Moving, copying and renaming](/folders#folders-moving). A copied file gets a new, free name. |
| **Compress into a zip**, **Extract here** | Packs the selected files and folders into a zip file in the current folder, or unpacks a zip file into a new folder. File types that can run on a web server are not extracted. |
@@section-after photos
## Artifacts {#artifacts}

Everything made in the [Artifact Canvas](/artifact-canvas) in one place, whatever folder it is saved in: pictures, animations, videos and presentations, the newest change first. Choose **Artifacts** in the File Manager's panel, under **Pictures**. The chips above the list, each with its number, narrow it to one kind.

Double-click one and it opens in the canvas with its layers, ready to go on. In the other views a small badge marks the same files, and the preview panel says **Made in the Artifact Canvas** with the number of saved versions. A file that is changed outside the canvas later, rotated or optimized for example, has lost its layers and leaves this view.
@@text
Open the upload window with **New › Upload Files or Folders** in the File Manager, with **Upload Files or Folders** in a folder's right-click menu, or from the left menu under **Files**. ==> Open the upload window with **New › Upload Files or Folders** in the File Manager, or with **Upload Files or Folders** in the right-click menu of a folder in the tree.
@@part-replace upload-files-create
### Creating a file {#upload-files-create}

**New › New File** asks for a name and makes an empty text file, which opens at once to write in. Leave the ending out for a `.txt` file, or type one the text editor knows, such as `notes.md` or `data.csv` (see [Edit File](/files#edit-file)). A name that is taken is refused. In the Files view, a new file goes into the top folder of the site.

**New Spreadsheet** and **New Document** in the same menu make an Excel or a Word file; see [New spreadsheets and documents](/folders#folders-office-new). **New Image** and **New Presentation** open the [Artifact Canvas](/artifact-canvas#blank-canvas) with a blank canvas in a preset size or one you type, for a banner or a placeholder made without leaving the site.
@@text
- Press **Pick from Google Drive**, **Pick from OneDrive** or **Pick from Dropbox**, next to **Select File(s)**. ==> - Press **Pick from Google Drive**, **Pick from OneDrive** or **Pick from Dropbox**, beside **Choose files**.
At the top, the window shows the file itself: a picture, video, sound or PDF is displayed, and a text file opens in a code editor (see below). Under it are the file's properties, and a line with its type, size, picture dimensions and last change. ==> The line at the top holds the file's name, its size, the tools for its kind, **Save** and a menu (the three dots). Under it the window shows the file itself: a picture, video, sound or PDF is displayed, and a text file opens in a code editor (see below). **File details** holds the properties, and a line with the type, size, picture dimensions and last change.
@@part-replace edit-file-properties
### Properties {#edit-file-properties}

| Field | Description |
| --- | --- |
| **Name** | Click the name at the top of the window to change it; it is saved with **Save**. It is also the file's address on the site, so it must be unique among pages, files and short links, and it goes through the same rules as an upload (see [File names](/files#upload-files-names)). |
| **Folder** | The folder the file is in; its access control decides who can view or download the file. Only folders you have edit rights to are offered. |
| **File Description / Photo Gallery Caption** | A description of the file. It is the caption in photo galleries, the text shown next to the file in folder views, and the `alt` text when you copy a picture's address as HTML. Visitors may see it. |
| **Design File** | Administrators and Designers only. Marks it as a design file managed by site designers. |
| **Theme** | Only for a stylesheet marked as a design file. On, the file is listed on the [All Themes](/design#themes) screen and in the theme preview. |

Click **Save**; the window stays open. If you close it with unsaved changes it asks first, and offers **Save and close**, **Close without saving** and **Cancel**.

When you rename a file that pages or other records refer to, Pinegrap lists those places and offers **Send visitors of the old address here (301 redirect)**, on by default. Managers and above see that switch; a User is told to ask a manager. The links in your pages are not rewritten, so update them when you can. Renaming many files at once adds no redirects.
@@part-replace edit-file-tools
### Tools {#edit-file-tools}

The tools at the top of the window depend on the kind of file:

- **Edit in Artifact Canvas**: for pictures (except SVG) and for videos the canvas can open; see [Editing pictures](/files#image-editor).
- **Rotate Right** (the arrow button): turns a picture a quarter turn clockwise, for example a phone photo taken sideways. Press it again for a half turn. The turn is saved at once; other changes in the window are kept.
- **Open in new tab** and **Download**: in the three-dot menu, for every file.
- **Save a copy as PNG**, **JPG** or **WEBP**: in the same menu for an SVG drawing, saves a picture version beside it.
- **Convert this SVG to PNG, JPEG or WebP**: a switch under **File details** for an SVG. Pick the **Format**, and leave **Create a copy instead of replacing the original** on to keep the drawing.
- **Edit CSS**, **Edit Theme**, **Edit JavaScript** and the like: for a design file, opens its own editor and comes back here. Designers and Administrators only.

Optimizing a picture is done from the right-click menu; see [Optimizing images](/files#optimize-images).
@@drop-part edit-file-classic
@@section-intro optimize-images
Large pictures slow pages down. Pinegrap can compress pictures you have already uploaded, scale oversized ones down, and keep a lighter WebP copy of each. You decide which pictures to process. Only one thing happens by itself, and only if you set it: with **Shrink Pictures On Upload Above**, a picture that is longer than your limit is made smaller as it arrives. The work is done on your own server, with the Imagick or GD image library; if neither is installed, the commands report that images cannot be optimized.

All commands are in a picture's right-click menu, and, with several pictures selected, as bulk commands and in [Bulk Edit Files](/files#files-bulk-edit). You need edit rights to the pictures.

| Command | What it does |
| --- | --- |
| **Optimize this image** / **Optimize all** | Compresses the picture without changing its size and replaces the original file. Offered for JPG, PNG, GIF, BMP, TIFF and WebP pictures that are not optimized yet. The result reports the size before and after. A picture that cannot be made smaller is marked as optimized anyway, so it stops appearing in the **Not optimised** filter. |
| **Resize to … pixels and optimize** / **Resize all to … pixels and optimize** | Scales the picture down so that its longest edge is the **Resize Files Down To** value, then compresses it. Offered only for pictures whose longest edge is above **Offer To Resize Files Above**, whether they are already optimized or not. |
| **Prepare WebP** / **Prepare WebP for all** | Makes the WebP copy of a JPG or PNG picture now, so the first visitor does not wait for it, and says how much lighter the copy is. The picture keeps its name, its address and its own format. |

>! Optimizing and resizing replace the original file and cannot be undone. Keep a copy elsewhere if you may need the original.

Animated pictures are left alone, because optimizing them would keep only the first frame. A picture too large for the server's memory is reported so you can resize it on your computer and upload it again.
@@part-replace optimize-images-settings
### Settings {#optimize-images-settings}

The sizes and quality are set under **Site Settings › Features › Images** (see [Site Settings](/site-settings)):

- **Shrink Pictures On Upload Above**: the longest edge, in pixels, that a picture uploaded to the library may keep. 0 leaves uploads as they are. When it has worked, the message after the upload says how many pictures were made smaller.
- **Offer To Resize Files Above** (default 2560 pixels): the resize command appears only for pictures whose longest edge is larger.
- **Resize Files Down To** (default 1920 pixels): the longest edge after resizing. The plain optimize command never resizes.
- **Quality When Resizing** (default 82): the quality used when a picture is scaled down.

The same section decides whether browsers are offered WebP and AVIF copies, and holds the product image settings, which also set the size limit that **Optimize images** applies in the [upload window](/files#upload-files-window).
