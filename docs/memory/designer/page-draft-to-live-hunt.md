---
name: page-draft-to-live-hunt
description: One page from draft to live with two people: whose title, address, folder, times and draft state stay when a Page Design Studio tab saves a page a colleague changed meanwhile, and what the save says
module: page_base_version
---

## Whose page settings stay when two people had the page open?
The Page Design Studio posts every page setting with a page it saves, also the ones its person never touched. The other screens that change them take no editing lock: the Pages list, Bulk Edit, the file manager, the API, approved Workspace changes, the publish job, another page taking the home flag.
- A setting the tab did not change keeps its stored value. Before, a colleague's new page name was written back and its redirect removed, with no message.
- A setting both changed takes the tab's value.
- The save names the settings in both cases, once: `base_hash` keeps two digests a setting, `tab:stored`, when they differ (`pg_page_base_settings_merge()`).
- A title or description kept from the stored page keeps its stored AI mark.

## What if the page went on or off the site meanwhile?
- The tab saves a draft, the page is live by now: that page is not saved, or unfinished work would be on the site. The message says to press Publish.
- The tab publishes a live page somebody took off: it stays off, the changes are saved as a draft, and pressing Publish again puts it back.

## Which saves are not compared?
A base without digests (the API, an editor open since before the update) and the form settings of the page's own form, which are still written as the tab holds them.
