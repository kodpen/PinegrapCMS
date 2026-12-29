---
name: api-campaign-profiles
description: /campaigns/profiles CRUD (#6353): shared write path, owner access checks, profiles turned into flows (#13569), partial updates, schedule time, refusals, user-role rows
module: email_campaign_profiles
---

## Where is a profile written?
- `includes/fn/email_campaign_profiles.php`: `pg_email_campaign_profile_save($id, $values, $user_id)` (0 creates; columns of `pg_email_campaign_profile_columns()`), `_delete()`, `_name_taken()`. `add_email_campaign_profile.php` and `edit_email_campaign_profile.php` call them and keep no SQL for the row; the import still writes its own rows.
- Handlers: `includes/api/resources/campaign_profiles.php`, ids `campaigns.profiles.*`: list (newest first, cursor; filters `action`, `enabled`, `q` on the name), get, create (201), update (POST, PATCH also accepted), DELETE and its `POST …/delete` twin. All writes take X-Dry-Run. No events.

## Which checks run before a write?
- The form's value rules through `pg_email_campaign_profile_values_problem()` (the import's check): 422.
- `subject` and `from_name` must not be blank (the form requires them; the import does not check them).
- Access from the API owner, not the session: `pg_email_campaign_profile_owner_access_problem($values, $user_id, $role)`. The item and page must exist (the screen's pickers guarantee it, a body does not). A user-role owner needs a calendar of the event in `users_calendars_xref`, edit access to the custom form's folder, its own followed profile, and a body page in a public/guest/registration folder or one it may edit. The panel's `pg_email_campaign_profile_access_problem()` still reads `USER_ID`/`USER_ROLE`, which the API never defines.
- A stored profile a flow was made of (`pg_profile_flow_converted()`, includes/fn/campaign_profile_switch.php) is never written over or deleted: 409 `campaign_profile_became_flow`, "This profile became a flow; change the flow instead." (`api_campaign_profile_converted_problem()`, pure), as the screens send it to its flow. Before (#13569), `enabled=true` on a converted head mailed every order twice, by the profile and its flow.
- A "campaign sent" trigger goes through the form's `pg_email_campaign_profile_follow_problem()`: a followed profile a flow was made of ("…became a flow; add the e-mail to the flow instead.") or a ring is 422. Before, a profile following a converted one joined its chain, left My Campaign Profiles and was never sent.
- A name another profile has: 409 `campaign_profile_name_taken`.
- Commerce actions need `ECOMMERCE` (a profile that already has the action keeps it while the shop is off, `shop-off-form-choices.md`) and an owner of role < 3 or with the e-commerce right; booking actions need `pg_booking_ready()`, else 503 `service_unavailable`.

## How does an update read?
- `api_campaign_profile_values()` lays the sent fields over the stored row; the action then settles `action_item_id`, `schedule_period`, `schedule_base` as the form does (`pg_email_campaign_profile_action_values()`): every action but `calendar_event_reserved` sends after the action.
- `schedule_time` is `HH:MM` on the 24-hour clock; `''`/null means any time (stored `00:00:00`, answered null); a chosen `00:00` is stored `00:01:00`. The form's `validate_time()` is skipped for it, since it reads the site's clock format.
- `page_id` sent while the format is not html is stored, answered as null, and named in `warnings` of the answer and of a dry run (`api_campaign_profile_unused_page_text()`, #23498). Before, the null came back without a word.

## Who sees which rows?
- Role < 3 every profile; a user-role owner with the e-mail right only the profiles it created (404 for the rest), as `view_email_campaign_profiles.php`.

## Where are the stored values printed?
- Name, subject, from name and addresses are printed through `h()` on the profile list, the campaign list and history, and the edit campaign screen; the picker options escape the name in `get_email_campaign_profile_options()`. The API stores the same text the form does.
