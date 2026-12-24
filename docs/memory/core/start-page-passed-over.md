---
name: start-page-passed-over
description: A start page the person cannot open now (its private folder's access ended, the Recycle Bin, deleted) is passed over at every sign-in and link: pg_user_start_page_name(), who is asked, what is not
module: panel_entry
---

## What happens at the sign-in when the start page cannot be opened?
- It is passed over: the sign-in goes on to the panel or My Account, and the links to it (My Account, Folder View, the user menu) are left out. The stored `user.user_home` stays, so access given again brings it back.
