---
name: product-group-members-in-parts
description: Edit Product Group opens with the rows of the first 100 members and saves only what was changed on the screen (#21493): the member_changes field, what a save without JavaScript does
---

## How does Edit Product Group open fast with thousands of products?
- The "Products to Include" card draws the rows of the first 100 members and asks for the rest by a button or a search. A save posts one field, `member_changes`, applied to the members as stored at that moment, so a member that was not on the screen keeps its place and its featured mark.
