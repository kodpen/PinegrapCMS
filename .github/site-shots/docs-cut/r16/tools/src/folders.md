@@text
Open it from **File Manager** in the left menu. The **Files** entry of the left menu opens the same screen on its view across all files (see [Files](/files#files)). ==> Click **File Manager** in the main menu. Its panel opens with the views across all folders and the folder tree, and the screen beside it lists what you picked. To see every file in one list, choose **Files** there (see [Files](/files#files)).
@@part-replace folders-layout
### The screen {#folders-layout}

- **Toolbar** (top): the **New** menu, the **Import / Export** menu, **Up**, the path of the folder you are in (click any part of it to go there), the **Search** box, **Filters**, **Grid view**, **List view** and **More** (the three dots). The **Recycle Bin** button appears while something is waiting in the bin.
- **Main menu** (left): the views across all folders (**Files**, **Pictures**, **Artifacts**, **Pages**, **Short Links**), your **Pinned** and **Recent** folders, the folder tree under **Folders**, and under **Shared Items** the **Shared Folders** report and **Backups**. With the ERP module enabled, people with ERP rights also see **ERP Files**.
- **Content area** (middle): the folders, pages and files of the current folder or view, as tiles or as a table.
- **Preview panel** (right): details of the selected item: a preview, its type, size, dimensions, folder, access control, description and last change, with buttons such as **Edit**, **Download** and **Where is it used?**. For a folder it shows its access control, sorting, archive state and page styles. For a page it also shows its **Status**: **Live on the site**, or for a draft **Draft - not on the site**.
- **Status bar** (bottom): how many folders, pages and files are listed and how much disk space files use. When you select items, it turns into a bar of actions for the selection, with the rarer ones behind the three dots.

Switch the **Preview panel** on and off under **More**. That menu also reaches every view, which helps on a phone, where the main menu is closed. **Watch the tour** there replays the short guided tour of the screen.
@@text
Besides browsing folder by folder, the sidebar offers lists that ignore the folder structure. ==> Besides browsing folder by folder, the main menu has lists that ignore the folder structure.
- **Pictures**: every image file. See [Pictures](/files#photos). ==> - **Pictures**: every image file. See [Pictures](/files#photos). **Artifacts** beside it lists what was made in the Artifact Canvas; see [Artifacts](/files#artifacts).
@@part-replace folders-new
### Creating things {#folders-new}

The **New** button adds items where you are standing. Inside a folder it offers:

- **New Folder**: a folder named "New Folder" appears with its name ready to type. It inherits access control and page styles from the folder it is in until you change them; see [Create / Edit Folder](/folders#create-edit-folder).
- **Upload Files or Folders**: see [Upload Files](/files#upload-files).
- **New File**: asks for a name, then opens the empty text file to write in; see [Creating a file](/files#upload-files-create).
- **New Spreadsheet** and **New Document**: an Excel or Word file you can fill in right away; see [New spreadsheets and documents](/folders#folders-office-new).
- **New Image** and **New Presentation**: open a blank canvas in the [Artifact Canvas](/artifact-canvas). The file is written when you save there.
- **New Page**: creates a page in the Page Design Studio. Designers and Administrators also see **New Page (Legacy)**, the classic page screen, which other people who may create pages find under the plain name **New Page**.

You can also drop files, and whole folders, from your computer straight onto the screen to upload them into the folder you are in. The **Import / Export** menu (Administrators and Designers) offers **Import ZIP File** and **Import ZIP for the Page Design Studio**; see [Import ZIP File](/design#import-zip-file).
@@part-replace folders-menus
### Right-click menus {#folders-menus}

**A folder in the tree:** **Open folder**, **Pin to the sidebar**, **New Folder**, **Upload Files or Folders** (into that folder), **Paste**, **Rename**, **Folder Settings**, **Access Permissions**, **Duplicate**, **Duplicate with Find & Replace** and **Delete**. The top folder of the site cannot be moved, duplicated or deleted.

**A folder in the content area:** the same, with **Quick look**, **Cut**, **Copy**, **Move to...**, **Copy to...** and **Compress into a zip**.

**A file:** **Open in new tab**, **Quick look**, **Edit**, **Where is it used?**, **Download**, **Send to a channel**, the picture tools (**Edit in Artifact Canvas**, **Export settings…**, **Optimize this image**, **Prepare WebP**, see [Optimizing images](/files#optimize-images)), **Mark as Design File** (Designers and Administrators), **Copy address**, **Cut**, **Copy**, **Move to...**, **Copy to...**, **Rename**, **Duplicate**, **Compress into a zip**, **Extract here** (for a zip file) and **Delete**. In the views across all folders, **Open containing folder** takes you to where the file lives.

**Empty space:** **View** (grid or list, tile size, list columns), **Sort by** (name, type, size, last modified, ascending or descending), **Refresh**, **New**, **Paste** and **Select All**.

With several items selected the menu also offers **Rename … item(s)...**, **Bulk edit files** and the picture tools for all of them. From the keyboard, the Menu key or `Shift` + `F10` opens the menu of the current item.

**Edit** on a page opens the page editor. A folder has no edit screen: its name is changed in place, the rest under **Folder Settings** and **Access Permissions**.
@@text
For a file, the name is its address on the site; see ==> For a file, the name is its address on the site, so you are asked whether visitors of the old address should be sent to the new one; see
@@part-replace folders-classic
### Classic views {#folders-classic}

Under **More › Classic views**, **Pages** opens the page list as a screen of its own, with its columns, filters and quick edit (see [Pages](/pages#pages)). The older file list is gone; the **Files** view does its work.
@@part-replace folders-office-new
### New spreadsheets and documents {#folders-office-new}

Start a spreadsheet or a Word document right in a folder of the site, with no office program on your computer.

- Open the folder in the File Manager.
- Open the **New** menu and choose **New Spreadsheet** or **New Document**.
- Type a name. The empty file opens at once for editing; see [Word and Excel Files](/files#edit-file-office).

You need edit rights to the folder, and it does not work in the Recycle Bin. In a Workspace channel, the message box's attachment menu makes the same two kinds of file.

To share a file with your team, right-click it and choose **Send to a channel**, then pick a Workspace channel you may write in, with a line of your own if you like. A copy is posted; the original stays where it is. Files of the Workspace folder itself are not offered; forward their message in the Workspace instead.
@@text
- Deleting a folder that still has content asks you to type the folder's name; deleting several items at once asks you to type `CONFIRM`. Empty folders and single items go straight to the bin (and can be undone). ==> - A single file or page and an empty folder go straight to the bin, with **Undo** in the message that follows. Several files ask once, with a button. Deleting a folder that still has content asks you to type the folder's name, and a selection that holds a folder, a page or a short link asks for `CONFIRM`.
- Items still in the bin after 30 days are deleted permanently. ==> - Items still in the bin after 30 days are deleted permanently. An Administrator can set another number, from 1 to 365 days, under **Site Settings › Visitors and privacy › How long we keep data**.
@@section-intro create-edit-folder
You can create a folder inside any folder you have edit rights to. A folder sets the access control and the page styles for the pages and files inside it, or passes on those of its parent folder.

In the File Manager, go to the folder that should hold the new one and choose **New › New Folder**, or right-click a folder in the tree and choose **New Folder**. Type the name and press `Enter`. Everything else is inherited until you change it, and it is changed where you stand, without a screen of its own.
@@part-replace create-edit-folder-information
### What you can change, and where {#create-edit-folder-information}

| To change | Do this |
| --- | --- |
| **The name** | Right-click the folder and choose **Rename**, or press `F2`. It is shown in the File Manager and in folder pick lists, and it does not appear in the addresses of pages or files. |
| **The parent folder** | Drag the folder onto another one, or use **Move to...** or **Cut** and **Paste**. You need edit rights to the new parent, and a folder cannot be moved into itself or into one of its own sub-folders. The top folder stays where it is. |
| **Who may see it** | **Access Permissions**; see [Access Permissions](/folders#access-permissions) and the types below. |
| **Its place in the list, archiving, page styles** | **Folder Settings**; see [Folder Settings](/folders#folder-settings). |
@@drop-part create-edit-folder-content
@@part-replace create-edit-folder-edit-screen
### Copying and deleting {#create-edit-folder-edit-screen}

- **Duplicate** copies the folder with everything inside it. **Duplicate with Find & Replace** copies the folder and the pages directly in it and changes words in the copies; see [Duplicate Folder](/folders#duplicate-folder).
- **Delete** sends the folder and everything inside it to the [Recycle Bin](/folders#recycle-bin). If form fields save their uploads into the folder, you are told how many before it goes. A User needs the right to delete pages when the folder holds pages, and only Designers and Administrators can send design files to the bin.
@@section-intro access-permissions
Right-click a folder and choose **Access Permissions** to open this panel beside the File Manager. You need edit rights to the folder.

- **Access Control**: the folder's access control type, with **Default (inherit)** as the first choice. When the folder inherits, the panel names the folder the type comes from.
- **User rights** (Administrators, Designers and Managers only): the people with the User role who have a right to this folder, each with **None**, **View** or **Edit**. A right that comes from a folder above is marked. To add somebody, type a name, username or e-mail address into **Add a user**. **View** can have an end date under **Access ends on**; leave it empty for access with no end. Rights also apply to all folders within this folder.

Click **Save** to apply. Folder rights only matter for Users: Administrators, Designers and Managers already have access to every folder.

> **View** rights let a User see a private folder's pages and files on the site. **Edit** rights let a User change the folder's contents in the control panel, and make the File Manager appear in that User's menu.
@@section-intro folder-settings
Right-click a folder and choose **Folder Settings**. You need edit rights to the folder.

| Field | Description |
| --- | --- |
| **Sorting** | The order of this folder among the folders beside it, as a whole number from -9999 to 9999. |
| **Archive** | For pages and files no longer in use. The pages directly in this folder answer visitors with 410 (gone), and its pages and files leave the Pages, Files and Pictures views, the site search and the editors' pickers. Sub-folders are not archived. The files stay reachable at their addresses for anyone the access control allows. |
| **Desktop Page Style** | Administrators, Designers and Managers. The page style used by pages in this folder that do not choose their own. **Default** takes the parent folder's and names it. |
| **Mobile Page Style** | The same for visitors on mobile devices. |

On the top folder the panel holds the two page styles alone: they are the default page styles of the whole site. Click **Save** to apply.
@@section-intro duplicate-folder
Right-click a folder and choose **Duplicate with Find & Replace**. This screen copies the folder and the pages directly inside it, with the chance to find and replace text in the copies. It does not copy sub-folders, pages in sub-folders, or files. The copy is placed in the same parent folder, keeps the original's access control, page styles, sorting and archive setting, and gets a free name (for example `Products[1]`).

To copy a folder with everything inside it, use **Duplicate** or copy and paste in the [File Manager](/folders#folders-moving) instead.

You need edit rights to the parent folder and the right to create pages.
@@text
Click **Duplicate**. When it is done, you are taken to the Edit Folder screen of the new folder. ==> Click **Duplicate**. When it is done you are back in the File Manager, and a message names the new folder and the pages that were copied.
