<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guide's forms topic (includes/fn/agent_guide.php): forms, their
 * submissions and collections - the records, the tool for each job, what a
 * write needs first and the frequent mistakes. Tools are named as
 * {tool:route.id}; the update takes what the create takes, through the one
 * check api_form_submission_answers(), which tests/agent_guide_areas_test.php
 * holds the text to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

function pg_agent_guide_forms_sections() {

	return array(

		array(
			'id'      => 'records',
			'heading' => 'The records',
			'lines'   => array(
				'Form: a page that carries fields, so a form id is a page id. Its fields are made on the page by a person; no tool adds a form or a field.',
				'Field: name (what an answer is addressed by), label, type, required, options for a choice field, office_use_only for one the visitor never sees. A rich text area says rich_text, html_allowed and max_length.',
				'Submission: one filling-in of a form, with its answers, reference_code and complete. A half-written one (complete false) is not listed unless asked for.',
				'Collection: a form whose submissions are shown as pages of their own, such as blog posts: is_collection on the form, record_url_pattern for where a record is read, url on each record. A record keeps revisions.'
			)
		),

		array(
			'id'      => 'jobs',
			'heading' => 'Which tool for which job',
			'lines'   => array(
				'Find the form: {tool:forms.list}; read its facts with {tool:forms.get} (is_collection, record_url_pattern, framework) and its fields with {tool:forms.fields}.',
				'Read what came in: {tool:forms.submissions} (cursor paged, oldest first), one with {tool:forms.submission_get}.',
				'A new submission or collection record: {tool:forms.submission_create}.',
				'Change one: {tool:forms.submission_update} writes every field the create writes, with the same checks; a check box group or multiple pick list keeps only the choices sent, an empty value clears a field. A new e-mail address of the record: ask whether the account that sent it goes on seeing it; remove_sender true ends that. A record without an account: give_to_user_id gives it to one, once a person named the account.',
				'A picture for a record: {tool:files.create} with form_id, then its url in an <img> of the rich text answer.',
				array('topic' => 'content', 'text' => 'One with words on it: content/translated-picture.'),
				'A record\'s history: {tool:forms.submission_revisions}, {tool:forms.submission_revision_get}; put one back with {tool:forms.submission_revision_restore}.',
				'Remove one: {tool:forms.submission_delete}; it cannot be undone.'
			)
		),

		array(
			'id'      => 'writes',
			'heading' => 'Writing a record, in order',
			'lines'   => array(
				'1. {tool:forms.get}: is_collection, record_url_pattern, framework.',
				'2. {tool:forms.fields}: each field\'s name (an answer is sent as {name, value}), role (title, summary, category, cover, slug, status), format, multiple, upload limits, option values and a status option\'s publishes; html_allowed and max_length on the rich text field.',
				'3. {tool:forms.record_view}: the record page\'s parts in drawn order with their heading_level, the cover\'s width and ratio, the body\'s width, live_when (what a record needs to be shown).',
				'4. Pictures: {tool:files.create} with form_id, its url in an <img> of the body; the cover with form_id and field, then {name, file_id}.',
				array('topic' => 'content', 'text' => 'A cover with words: content/translated-picture.'),
				'5. Send with dry_run true first: the required fields, formats and option values are checked and nothing is written.',
				'6. Create as a draft (a status option whose publishes is false) unless the person asked to publish. If no option has publishes false, the form has no draft and the record can show on the site at once: unless the person asked to publish, tell them so and ask before you send it without dry_run. send_notifications e-mails the people the form tells, so leave it off unless asked.',
				'7. Tell the person visible, preview_url (preview_kind page: the public page; panel: signed in) and what removed lists.',
				'A reply to whoever filled in a form: {tool:forms.submission_reply} e-mails them at once in the person\'s name and cannot be undone; dry_run first, only when asked.'
			)
		),

		array(
			'id'      => 'mistakes',
			'heading' => 'Frequent mistakes',
			'lines'   => array(
				'Addressing an answer by its label, or a choice by its text instead of its option value.',
				'Sending a check box group as one joined value: send its name once per choice.',
				'Rich text with class attributes, framework classes or pictures from another site: html_allowed drops them, and the answer\'s removed names what went.',
				'An h1 in the body: the record page draws the title as the heading; start below its heading_level.',
				'Publishing on one\'s own: a status that publishes only when the person asked.',
				'Sending a file upload answer as a value: upload it with {tool:files.create} (form_id, field), then send {name, file_id}; a signature is refused.'
			)
		)

	);

}
