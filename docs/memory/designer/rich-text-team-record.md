---
name: rich-text-team-record
description: Which filter a record's rich text is printed through on the site: the team's when sender and last writer are both of the team, else the visitor's; who counts as the team, which places follow
module: editor
---

## Which filter does a stored rich text answer of a record go through when the site prints it?
- The rule looks at the sender (`forms.user_id`) and the last writer (`forms.last_modified_user_id`, 0 = never edited). Both of the team: the `staff` profile, so `class` and the styles stay and links are not marked. Anything else, a record without a sender too: the `visitor` profile ([[rich-text-profiles]]).

Related: [[rich-text-profiles]], [[custom-form-rich-text]]
