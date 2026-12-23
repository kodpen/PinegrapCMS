---
name: page-draft-to-live-hunt
description: One page from draft to live with two people: whose settings and draft state stay when a tab saves a page a colleague changed, and which settings a new version puts on the live page
module: page_base_version, page_bundles, page_schedule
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

## Which settings does a new version put on the live page?
The ones changed in it, besides tree, title and description: search and sitemap switches, keywords, canonical address, meta tags, JSON-LD, comments (`pg_page_bundle_settings_columns()`). Before, "Publish" answered done, the page kept its old settings and the draft went to the Recycle Bin with the new ones. A release bundle's replacement works the same.
- Compared with the copy's oldest revision, which its first save makes from the page as copied; a setting only the site changed stays.
- Changed on both sides counts as "changed since": the sheet asks "Replace anyway".
- The write first records the live page as it stands, because the Pages list changes settings without a revision. A take-back returns to that record, and leaves a setting changed on the site since.
- Name, folder, home flag and times stay the live page's; the settings of the page's form are not carried.

## What if a page is renamed while it is off the site?
The old address, and its translated one, redirects as for a live page. Before, every draft counted as never published: once back, the page's old address answered 404 and nobody was told. A page whose stay on the site left no revision (put there only from the Pages list) is still not recognised.

## How does a colleague who opens a draft see that it is one?
The page panel's "Page Information" starts with "Status": draft, not on the site, and the time it goes on; a live page shows the time it comes off, or no status row (`pg_page_schedule_facts()`). Before it said only "Access: Private" and gave the folder as the reason it was out of the sitemap.
