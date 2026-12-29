---
name: workspace-ai-owner-row-functions
description: A Site API read narrowed by the calling application's owner (or a Workspace read of its viewer) has a _for row function; Pinegrap AI runs it with the asker, never a made-up application (PP3c, PP3d)
---

## How does Pinegrap AI read a route narrowed by the application's owner? (PP3c #17339)
- A handler that reads `api_current_app()['owner']` or `erp_api_owner()` is split: the handler passes its application's owner to its row function, named the handler with `_for` (`api_forms_list_for($owner, $params)`, `erp_api_quote_templates_list_for()`), which holds the body.
- read_site, read_module and read_report run the row function with `api_load_owner()` of the asker (`ws_report_ai_route_for()` in `report_ai.php`); one without runs only if `ws_report_ai_plain_routes()` names it. A panel request is never given an application.
- An assistant's read of a module is made with the rights of the person who asked (`tests/load_by_entry_point_asker_rights_test.php`).
- A helper that takes `$owner = null` reads `api_reads_for($owner)` (`includes/api/owner.php`): the person given, else the application's owner, else a person who holds no right; a missing role is never 0.
- Shared helpers take the owner too: `api_form_submission_owned($form, $submission, $owner)`, `api_campaign_load_or_fail($id, $owner)`, `api_campaign_profile_load_or_fail()`, `api_volunteer_programmes_seen($owner, $programme)`, `api_application_program_reached($id, $owner)`.

## Which handlers have one?
- Orders: `api_orders_get` (#21923: every order the assistant read wrote `Undefined array key "role"`).
- Forms: `api_forms_list`, `api_forms_get`, `api_form_fields`, `api_form_submissions`, `api_form_submission_get`, `api_form_submission_replies`, `api_form_submission_revisions`, `api_form_submission_revision_get`, `api_form_record_view`, `api_application_programs_list`, `api_application_program_entries`.
- Campaigns: `api_campaigns_list`, `_get`, `_recipients`, `_sms_list`, `api_campaign_profiles_list`, `_get`. Volunteers: `api_volunteer_programmes`, `_shifts`, `_hours`.
- Calendars: `api_calendars_list`, `api_calendar_events_list`, `_get`, `api_calendar_locations_list`, `_get`, `api_calendar_event_reservations`. Bookings: `api_bookings_list`, `_get`, `_slots`.
- Visitors: `api_reports_top_content`, `api_reports_pages`.
- ERP: `erp_api_quote_templates_list`, `_get`, `erp_api_dashboard`, `erp_api_reports_cash_forecast`. The cash flow keeps `ws_report_ai_cash_flow()`.

## How are the Workspace reads of ws_api_viewer() split? (PP3d)
- The handler passes `ws_api_viewer()` to `<handler>_for($viewer, $params)`: `ws_api_my_day_get_for`, `ws_api_time_list_for`, `ws_api_plan_get_for`, `ws_api_departments_list_for`, `ws_api_commands_list_for`, `ws_api_meeting_link_get_for`.
- `ws_report_ai_route_for()` gives a row function whose name starts `ws_api_` (`ws_report_ai_runner_takes_viewer()`) `ws_viewer()` of the asker, 403 for one who is no member, and `ws_report_ai_channel_passes` as a third argument.
- My day's row function takes that channel gate (`$passes`, a channel row => bool): the route passes `ws_claude_channel_allowed` for Claude's application, else none; Pinegrap AI leaves out lines of channels closed to it.
- The meeting link: the handler keeps `ws_api_person_only()` before its row function, which reads `ws_api_meeting_link_member_of($viewer['id'])`. The writes keep `ws_api_meeting_link_member()` and stay the person's own device.

## What does a new owner-narrowed read route do?
- Put the body in `<handler>_for($owner, $params)` and let the handler pass `api_current_app()['owner']`; read the owner only from the parameter. Then the assistant's reads need no special case.
- A Workspace route (`ws_api_` handler) takes the viewer instead: `<handler>_for($viewer, $params)`, the handler passing `ws_api_viewer()`.

Related: workspace-ai-read-module.md, workspace-ai-read-report.md, api/api-user-role-rows.md
