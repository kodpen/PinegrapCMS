---
name: github-link-disabled-maker
description: A GitHub repository link whose maker's account is disabled writes nothing in the channel: the delivery answers 500, the card says to link the repository again, enabling the account brings it back
module: github_links
---

## What happens when the person who made the link is disabled?
- Nothing runs in a disabled account's name (`core/user-disabled.md`). `ws_github_link_write()` asks `pg_user_id_is_disabled()` for the link's `created_by` and refuses with the sentence of a maker who left the team: "The person who made the link can no longer post in the channel. Link the repository again."
- The delivery answers 500 `not_written`, its id is given back and the sentence stands on the link's card. The link and its hook stay: once the account is enabled, the next delivery, or GitHub's Redeliver, is written and clears the card.
- The sentence is drawn in the rose text of a failure: `pg-field-help pg-field-error`, the pair the stylesheet colours; `pg-field-error` beside another class stays grey.

## What was the symptom?
- `ws_viewer()['member']` reads the role and the Workspace right only, so it stays true for a disabled account: pushes and pull requests kept appearing in the channel as written for that person (#18270).

## Do other integrations write for the person who set them up?
- A repeating task (`ws_recurrence_actor()`) asks `ws_team_ids()`, which leaves disabled accounts out. An application writing through the API is refused at sign-in (`api_load_owner()`).
