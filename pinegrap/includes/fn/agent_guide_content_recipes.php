<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The content topic's recipes: sub-topics read as content/<name> over
 * GET /guide, the MCP server's guide_read, pinegrap://guide/content/<name>
 * and the panel's agent_guide.php. translated-picture: a picture with words
 * on it that every language shows in its own words, for a person in the
 * control panel and for an agent with the tools. The screens and buttons it
 * names in quotes are lang() texts of the panel;
 * tests/agent_guide_content_recipes_test.php holds them, the tools and the
 * fields to the code, and the text to the size of a topic.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

/**
 * The content topic's recipes, in the order they are listed: name => title,
 * when, builder (the function giving its sections).
 *
 * @return array
 */
function pg_agent_guide_content_subtopics() {

	return array(
		'translated-picture' => array(
			'title'   => 'A picture with translated words',
			'when'    => 'Before putting a banner, cover or other picture with words on it on a site with more than one language.',
			'builder' => 'pg_agent_guide_recipe_translated_picture'
		)
	);

}

function pg_agent_guide_recipe_translated_picture() {

	return array(

		array(
			'id'      => 'order',
			'heading' => 'The order that works',
			'lines'   => array(
				'A ground picture without words, words on it as text layers, saved to Files, put on the page, the page saved, the words translated. Each language\'s picture is then drawn by itself.',
				'Words before page: the save of the page or article is what lists the picture\'s words for translation (or a first visit of it in another language). Were the words added later, save the page again.',
				'For articles, their widget must have "Include the contents in translation" on, or their words are never listed. A new widget of a collection has it on, unless each person sees only their own records. Elsewhere a person, no tool, turns it on in the "Page Design Studio" under "Translation", then presses "Scan for new texts" in "Translations"; save older articles again.',
				'The same holds for an article\'s own texts: they are translated only when its list or page takes the contents into the translation.'
			)
		),

		array(
			'id'      => 'person',
			'heading' => 'In the control panel',
			'lines'   => array(
				'"File Manager": under "New", "Upload Files or Folders" takes the ground picture; right-click it and choose "Edit in Artifact Canvas". Or start an empty one with "New Image".',
				'In the canvas: "Text", then "Add text" for each line, and "Save".',
				'On a page: in the "Page Design Studio" choose the file with "Select" at the image\'s "Source", then "Publish". In a blog article: "Picture…" in the image window of its rich text, and save the record.',
				'The words: open the picture in the canvas again, "Languages", then "Texts" in the language\'s row. Type each translation beside its source, "Save texts": a picture a page waits for is drawn at once.',
				'Or on "Translations": the language, then "Images" under "Other texts"; with an engine "Translate pending" does all. The pictures follow within minutes.',
				'In "Languages", "Picture drawn" is done; at "Look by hand" a text does not fit: "Correct by hand".'
			)
		),

		array(
			'id'      => 'agent',
			'heading' => 'With the tools',
			'lines'   => array(
				'The languages: {tool:translations.languages.list}.',
				'The ground picture: one {tool:files.list} gives, or {tool:files.create}.',
				'Words and file in one call: {tool:files.drawings.create} with file (the ground picture), layers of type text, name and description (the alternative text). In the answer texts counts the layers, texts_left names words that stayed pixels, and layers_kept must be true. pending true: a panel page somebody has open still has to draw it.',
				'In an article: its url in an <img> of a rich text value, with {tool:forms.submission_create} or {tool:forms.submission_update}. A record with complete false counts once it is saved complete.',
				array('module' => 'workspace', 'text' => 'As an article\'s cover: {tool:workspace.changes.propose} in a channel they name; a person presses "Apply". For a stored one type form with its id and fields {files: {<cover field>: <id of the drawn file>}}; for a new one type record_new, action create, fields form, answers and files. The new one is saved for later: complete it with {tool:forms.submission_update}.'),
				'On a page: {tool:design.proposals.create}. No tool puts a picture on a page at once: a designer applies the proposal, and that save lists the words.',
				'The words: {tool:translations.strings.list} with language, group pictures and status pending. None there: the page or article is not saved yet, the article\'s contents are not in the translation (above; after the switch {tool:translations.refresh} scans too), or nothing is left.',
				'Translate all of them, for each language: {tool:translations.write} with the hash and text of each, status machine unless a person checked them; or {tool:translations.updates.start} with group pictures, where the language has an engine.',
				'No tool draws a language\'s picture or tells whether it is drawn. Give the person file.canvas_url: it opens the canvas, where "Languages" shows it.'
			)
		),

		array(
			'id'      => 'limits',
			'heading' => 'Limits',
			'lines'   => array(
				'Until every word of a language is translated, visitors see the source picture; a brand name is translated by writing it again. Never translated: letters that are pixels, a cover uploaded with form_id and field (only who may see the record opens it), pictures in e-mails, right-to-left languages.'
			)
		)

	);

}
