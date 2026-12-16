<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The recipes: sub-topics of the guide's designer topic, read as
 * designer/<name> over GET /guide, the MCP server's guide_read and
 * pinegrap://guide/designer/<name>, and by the Studio's Assistant with its
 * tool read_recipe (includes/designer_ai.php). Each says how a common job
 * on a page of the Visual Page Editor is done well: how the part is built,
 * how it looks, and what to check before proposing it. Each is held to the
 * size of a topic (pg_agent_guide_sizes()) by tests/agent_guide_recipes_test.php.
 *
 * The classes they name are the site's: pages are drawn on Bootstrap 5.3,
 * so each builder is site output for the Bootstrap 6 checks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_designer_bind.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_designer_vars.php');

/**
 * The recipes, in the order they are listed: name => title, when (one
 * sentence: when to read it), builder (the function giving its sections).
 * The Assistant's start lists them by these names (pg_design_ai_recipes()).
 *
 * @return array
 */
function pg_agent_guide_designer_subtopics() {

	return array(
		'hero' => array(
			'title'   => 'A hero that sells',
			'when'    => 'Before making or redoing the first section of a page.',
			'builder' => 'pg_agent_guide_recipe_hero'
		),
		'landing-page' => array(
			'title'   => 'A landing page',
			'when'    => 'Before building a page that leads a visitor to one action.',
			'builder' => 'pg_agent_guide_recipe_landing_page'
		),
		'shop-page' => array(
			'title'   => 'A shop page',
			'when'    => 'Before laying out a page that lists or shows products.',
			'builder' => 'pg_agent_guide_recipe_shop_page'
		),
		'forms' => array(
			'title'   => 'Forms people finish',
			'when'    => 'Before placing or arranging a form on a page.',
			'builder' => 'pg_agent_guide_recipe_forms'
		),
		'type-and-colour' => array(
			'title'   => 'Type and colour',
			'when'    => 'Before changing fonts, sizes, colours or contrast.',
			'builder' => 'pg_agent_guide_recipe_type_and_colour'
		),
		'pictures' => array(
			'title'   => 'Pictures that fit',
			'when'    => 'Before placing, sizing or drawing a picture.',
			'builder' => 'pg_agent_guide_recipe_pictures'
		),
		// An operation's own sub-topic (agent_guide_designer_bind.php).
		'bind-list' => array(
			'title'   => 'A list bound to a collection',
			'when'    => 'Before showing a collection\'s records in a list drawn on a page.',
			'builder' => 'pg_agent_guide_recipe_bind_list'
		),
		// An operation's own sub-topic (agent_guide_designer_vars.php).
		'move-to-variables' => array(
			'title'   => 'Values moved to variables',
			'when'    => 'Before moving the colours, sizes or fonts a page repeats to the design\'s variables.',
			'builder' => 'pg_agent_guide_recipe_move_to_variables'
		)
	);

}

/* @pg-site-output */
function pg_agent_guide_recipe_hero() {

	return array(

		array(
			'id'      => 'build',
			'heading' => 'How it is built',
			'lines'   => array(
				'One section at the top of the page: a headline, one sentence under it, one main button, at most one quieter second button, and a picture or a background.',
				'Look for a ready part first (in the Studio find_components with "hero"), place it with the place_component operation and change its words; build it yourself only when none fits.',
				'Bootstrap 5: section.py-5 > .container > .row.align-items-center with a .col-lg-6 of text and a .col-lg-6 picture; on a phone the columns stack, text first.',
				'A picture behind the text: give the section a class of your own and write background-image, background-size:cover and background-position:center in the page CSS, with a dark layer (linear-gradient(rgba(0,0,0,.5),rgba(0,0,0,.5)) before the url) so white text can be read.'
			)
		),

		array(
			'id'      => 'words',
			'heading' => 'The words',
			'lines'   => array(
				'The headline says what the visitor gets, in under ten words; the sentence says for whom or how; no slogan that could stand on any site.',
				'The button names the action ("Book a table", "See the menu"), never "Click here" or "Submit"; the second button is the quieter way ("How it works").'
			)
		),

		array(
			'id'      => 'look',
			'heading' => 'The look',
			'lines'   => array(
				'The headline h1 with display-5 fw-bold (display-4 on a short headline); the sentence with lead; text no wider than about 20 words a line (col-lg-6, or max-width:36rem).',
				'Main button btn btn-primary btn-lg, second btn btn-outline-secondary btn-lg, together in d-flex flex-wrap gap-2.',
				'Room: py-5 at least; on a large screen min-height:60vh with d-flex align-items-center, never 100vh, which hides that the page goes on.',
				'Colours from the design: text-bg-primary or bg-body-tertiary rather than a written hex, so a change of the design\'s colours carries.'
			)
		),

		array(
			'id'      => 'check',
			'heading' => 'Before proposing it',
			'lines'   => array(
				'One h1 on the page: an h1 already there becomes an h2.',
				'Every button\'s link goes to a page of the site or to the id of a section on this page.',
				'A picture has alt words saying what it shows; words over a picture keep a contrast of 4.5:1 or more.'
			)
		)

	);

}

/* @pg-site-output */
function pg_agent_guide_recipe_landing_page() {

	return array(

		array(
			'id'      => 'build',
			'heading' => 'How it is built',
			'lines'   => array(
				'One goal and one action for the whole page (book, buy, sign up, call); every section leads to it.',
				'Sections in this order, each a <section> with py-5 and a .container: hero (designer/hero); three to six benefits as cards or icon rows; how it works in three steps; proof (reviews, logos, figures); questions as an accordion; the action once more; the footer.',
				'Ready parts first (in the Studio find_components with "features", "steps", "testimonial", "pricing", "faq" or "cta"); place each with the place_component operation, then write its words.',
				'Alternate the ground between sections (bg-body and bg-body-tertiary) so they read as separate without lines.'
			)
		),

		array(
			'id'      => 'words',
			'heading' => 'The words',
			'lines'   => array(
				'A benefit is what the visitor gains, not what the product has: "Ready in ten minutes", not "Fast engine".',
				'Each section has an h2 that says its point; no section without a heading.',
				'The action\'s button has the same words in the hero and at the end.'
			)
		),

		array(
			'id'      => 'look',
			'heading' => 'The look',
			'lines'   => array(
				'Cards of one row the same height: row-cols-1 row-cols-md-3 g-4 with h-100 on each card.',
				'Icons from Bootstrap Icons (bi bi-…) in the design\'s primary colour, one size for all (fs-2).',
				'One accent colour for actions; everything else in the body and muted text colours.'
			)
		),

		array(
			'id'      => 'check',
			'heading' => 'Before proposing it',
			'lines'   => array(
				'The page details: a title under 60 characters and a description under 160 that say the offer (the page_details operation).',
				'Every button leads to the one action; a form for it is a system widget a designer places (designer/forms).',
				'On a phone each section reads top to bottom with nothing wider than the screen.'
			)
		)

	);

}

/* @pg-site-output */
function pg_agent_guide_recipe_shop_page() {

	return array(

		array(
			'id'      => 'build',
			'heading' => 'How it is built',
			'lines'   => array(
				'The products themselves are system widgets: catalog_listing lists them, catalog_item_view shows one, shopping_cart the cart. In the page\'s HTML each is a <pg-keep>: move it, never write its inside; a designer places a new one.',
				'Around the list: a short heading section (the group\'s name and one sentence), then the listing, then reasons to buy (delivery, returns, payment) as three short columns.',
				'A product page: the item view first; under it what is not in the product\'s record (sizes, care, delivery) and related products.',
				'Never copy a price, a stock figure or a product name into the page\'s own text: it would not follow the store.'
			)
		),

		array(
			'id'      => 'look',
			'heading' => 'The look',
			'lines'   => array(
				'Give the listing room: a .container, not a narrow column; nothing beside it on a phone.',
				'The reasons to buy with an icon each (bi bi-truck, bi bi-arrow-repeat, bi bi-shield-check), small text, on bg-body-tertiary.',
				'The widget\'s settings (columns, how many, sort) are its data-pg-props, changed with set_props; its look beyond them through a class of your own on a parent and rules in the page CSS.'
			)
		),

		array(
			'id'      => 'check',
			'heading' => 'Before proposing it',
			'lines'   => array(
				'Every <pg-keep> of the page is still in it, where it belongs.',
				'No text of yours stands inside a widget, and no element is marked data-pg-bound changed.',
				'The page details name the group or the product, not the shop alone.'
			)
		)

	);

}

/* @pg-site-output */
function pg_agent_guide_recipe_forms() {

	return array(

		array(
			'id'      => 'build',
			'heading' => 'How it is built',
			'lines'   => array(
				'A form is a system widget (custom_form): its fields are made on the form\'s own page in the panel, and a designer places it. A proposal cannot write a <form>: arrange the page around the widget.',
				'Around the form: a heading that says what happens after sending ("We answer within a day"), one sentence, the form, and beside or under it another way (a phone number, an address).',
				'Two columns on a large screen (col-lg-7 form, col-lg-5 the other way), one on a phone.'
			)
		),

		array(
			'id'      => 'fields',
			'heading' => 'Fields people finish',
			'lines'   => array(
				'Ask for what is needed now, no more: every field more loses visitors. Name it in the panel when a form asks for much.',
				'Each field with a label over it, not only a placeholder; the required ones marked.',
				'The button says what is sent ("Send the question", "Book"), as the hero\'s does.'
			)
		),

		array(
			'id'      => 'look',
			'heading' => 'The look',
			'lines'   => array(
				'The form on a calm ground: a card (card p-4 shadow-sm) or bg-body-tertiary, with room around it.',
				'The widget\'s settings are its data-pg-props (set_props); its look through a class of your own on a parent and rules in the page CSS.'
			)
		),

		array(
			'id'      => 'check',
			'heading' => 'Before proposing it',
			'lines'   => array(
				'The form\'s <pg-keep> is still on the page, once.',
				'The words around it promise only what the site does after a submission.'
			)
		)

	);

}

/* @pg-site-output */
function pg_agent_guide_recipe_type_and_colour() {

	return array(

		array(
			'id'      => 'type',
			'heading' => 'Type',
			'lines'   => array(
				'Use the design\'s fonts ({tool:design.designs.list} gives body and heading); at most two families on a page. A new family is the design\'s, not a page\'s.',
				'Sizes from Bootstrap\'s scale (display-1 to display-6, h1 to h6, lead, small) rather than written pixels, so the steps stay even.',
				'Body text 16px or more, line height about 1.5, lines no longer than about 75 characters (a column, or max-width:65ch).',
				'Headings in order: one h1, then h2 for sections, h3 inside them; a heading is chosen for its place, its size by a class.'
			)
		),

		array(
			'id'      => 'colour',
			'heading' => 'Colour',
			'lines'   => array(
				'The design\'s colours are primary and secondary ({tool:design.designs.list}); use them through classes (text-primary, bg-primary, text-bg-primary, btn-primary) so a change of the design carries.',
				'One accent for actions; grounds from bg-body, bg-body-tertiary and bg-dark; muted text with text-body-secondary.',
				'A colour of your own goes into the page CSS under a class of your own, written once and used on every element that needs it.'
			)
		),

		array(
			'id'      => 'contrast',
			'heading' => 'Contrast',
			'lines'   => array(
				'Text against its ground: 4.5:1 at least, 3:1 for text of 24px or more, and for the edge of a button or a field.',
				'text-bg-<colour> sets a readable text colour with its ground; light text on a light picture needs a dark layer.',
				'Never tell anything by colour alone: an error has words, a link in text is underlined.'
			)
		)

	);

}

/* @pg-site-output */
function pg_agent_guide_recipe_pictures() {

	return array(

		array(
			'id'      => 'choose',
			'heading' => 'Which picture',
			'lines'   => array(
				'A picture the site has: one of the design\'s folder or an attached one; never an address of another site.',
				'One that shows the thing itself (the dish, the room, the people), not a general mood; the same light and colours across a page.',
				'A picture with words on it (a banner, a hero): in the Studio draw it with draw_picture, so its words stay text layers that can be translated and changed.'
			)
		),

		array(
			'id'      => 'size',
			'heading' => 'Size and fit',
			'lines'   => array(
				'Every <img> with img-fluid, so it never overflows its column; a fixed shape (16:9, 4:3, square) with ratio ratio-16x9 around it, or object-fit:cover and a set height in the page CSS.',
				'Width and height attributes as the file\'s, so the page does not jump while it loads.',
				'A picture below the first screen with loading="lazy"; the hero\'s picture without it.',
				'Size of the file to the place: 1600px wide for a full-width picture, 800px for a column, not more.'
			)
		),

		array(
			'id'      => 'words',
			'heading' => 'Alt words',
			'lines'   => array(
				'alt says what the picture shows in a short sentence ("Two cooks plating a risotto"), not "image" or the file\'s name.',
				'A picture that only decorates has alt="" and no role in the text.'
			)
		)

	);

}
