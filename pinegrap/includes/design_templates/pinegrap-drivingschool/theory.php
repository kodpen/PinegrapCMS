<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Driving School", its theory lessons online: a course of
 * one lesson a theory topic ($theory_topics, parts.php), its classroom and
 * lessons in the template's own private theory folder, and My Theory
 * Lessons, the signed-in learner's courses. Included after pages_public.php
 * in the same scope (its $rise); returns array('pages' => ...,
 * 'widgets' => ...).
 *
 * The pages carry the palette's Courses blocks (the learner's progress, each
 * lesson's state with Continue, "Mark as done" and the learner's courses),
 * drawn with their structure, classes and data-pg-course marks. Each block
 * is hidden: assets/js/pg_course.js, added while Site Settings › Features ›
 * Courses is on (Publish switches it on, 'features'), fills and shows it
 * once the course is set up on the Courses screen with the theory folder,
 * the classroom page and the lessons. Until then the blocks stay hidden and
 * the pages read as plain pages. A learner gets in by the theory folder,
 * which the school grants to their account with the enrolment.
 *
 * The rules of the road differ by country: the lessons are samples for the
 * school to write its own over.
 *
 * The helpers of this file are named tl_…, so they never take the place of
 * a helper another page file of the folder defines in the same scope.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$theory_pages = array();

// What each topic's lesson teaches, in the order of $theory_topics: its page
// key, how long it takes, the points and a question with its answer.
$tl_lessons = array(
    array('key' => 'signs', 'minutes' => 15,
        'points' => array(
            lang('A triangle warns you, a circle orders you, a rectangle informs you'),
            lang('A red ring says what you must not do, a blue disc what you must do'),
            lang('A solid line is not to be crossed; a broken one may be, when the road is clear'),
            lang('An officer\'s signal comes first, then the lights, then the signs, then the markings'),
        ),
        'question' => lang('The lights at a junction are off, and there is a stop sign. What counts?'),
        'answer'   => lang('The sign: stop at the line, then go when the road is clear.')),
    array('key' => 'rules', 'minutes' => 20,
        'points' => array(
            lang('Know who goes first at a junction before you reach it'),
            lang('On a roundabout, give way as the signs ask and signal when you leave it'),
            lang('Overtake only where you see enough clear road to finish it'),
            lang('The limit is the most you may drive, not the speed you have to drive'),
        ),
        'question' => lang('Two cars meet where the road narrows. Who waits?'),
        'answer'   => lang('The one whose side is blocked, unless a sign says otherwise.')),
    array('key' => 'hazards', 'minutes' => 20,
        'points' => array(
            lang('Look far ahead, then near, then in the mirrors, and start again'),
            lang('A ball on the road means a child is close behind it'),
            lang('Leave two seconds to the car in front, and twice that on a wet road'),
            lang('Slow down before the danger, not in it'),
        ),
        'question' => lang('A bus is standing at its stop. What do you expect?'),
        'answer'   => lang('People stepping out in front of it: slow down and be ready to stop.')),
    array('key' => 'first_aid', 'minutes' => 15,
        'points' => array(
            lang('Make the place safe first: hazard lights, warning triangle, bright vest'),
            lang('Call the emergency number and say exactly where you are'),
            lang('Do not move an injured person unless fire or traffic threatens them'),
            lang('Stay with them, keep them warm and talk to them until help arrives'),
        ),
        'question' => lang('Someone answers you but is bleeding. What do you do first?'),
        'answer'   => lang('Press firmly on the wound with a clean cloth, and keep pressing until help comes.')),
    array('key' => 'vehicle', 'minutes' => 15,
        'points' => array(
            lang('Check the tyres, the lights and the windows before a long journey'),
            lang('A red lamp on the dashboard means stop as soon as it is safe'),
            lang('An amber lamp means have it looked at soon'),
            lang('Set the seat, the mirrors and the belt before you start the engine'),
        ),
        'question' => lang('The oil lamp comes on while you drive. What do you do?'),
        'answer'   => lang('Stop in a safe place, switch the engine off and check the oil.')),
    array('key' => 'eco', 'minutes' => 10,
        'points' => array(
            lang('Change up early and keep the engine calm'),
            lang('Look ahead and lift your foot instead of braking late'),
            lang('Switch the engine off when you wait longer than a minute'),
            lang('Take out what you do not need: weight and a roof box cost fuel'),
        ),
        'question' => lang('The light ahead has just turned red. What saves the most fuel?'),
        'answer'   => lang('Lift off early and roll towards it in gear, so you may not have to stop at all.')),
);

// ── The course blocks ───────────────────────────────────────────────────
// A mark pg_course.js reads, and a block's hidden root.
$tl_mark = function ($name = '', $value = '') use ($attr) {
    return $attr('data-pg-course' . ($name !== '' ? '-' . $name : ''), $value);
};
$tl_block = function ($kind, $class, $name, $children) use ($el, $attr, $tl_mark) {
    return $el('section', $class, $name, $children, array('_attrs' => array($tl_mark('', $kind), $attr('hidden', ''))));
};
// A list whose first item is the row the script copies per lesson or
// course: the name as a link and the state badge. The script hides that
// item, so it carries no display utility (a d-* class would beat
// [hidden]); its inner line lays the row out.
$tl_list = function ($tag, $row_name) use ($el, $link, $span, $tl_mark) {
    return $el($tag, 'list-group mb-3', lang('List'), array(
        $el('li', 'list-group-item', lang('Row'), array(
            $el('div', 'd-flex flex-wrap justify-content-between align-items-center column-gap-3 row-gap-1', lang('Line'), array(
                $link($row_name, '#', 'link-body-emphasis', array($tl_mark('link')), array('_label' => lang('Name'))),
                $span(lang('Open'), 'badge text-bg-primary', lang('State'), array('_attrs' => array($tl_mark('state')))),
            )),
        ), array('_attrs' => array($tl_mark('item')))),
    ), array('_attrs' => array($tl_mark('list'))));
};

// A topic's road sign, as the theory page draws it: decoration, the topic
// is named beside it.
$tl_sign = function ($t, $class = '') use ($el, $span, $icon, $attr) {
    $shapes = array(
        'warn' => 'pg-drv-sign pg-drv-sign-warn',
        'ban'  => 'pg-drv-sign pg-drv-sign-ban',
        'info' => 'pg-drv-sign text-bg-primary rounded-3',
    );
    return $el('div', trim($shapes[$t['sign']] . ' ' . $class), lang('Road Sign'),
        array(isset($t['mark']) ? $span($t['mark'], '', lang('Text')) : $icon($t['sign_icon'])),
        array('_attrs' => array($attr('aria-hidden', 'true'))));
};

// ── The classroom ───────────────────────────────────────────────────────
// The progress and each lesson's state with Continue, and the lessons as
// cards led by their road sign; the classes at the branch stay beside them.
$tl_cards = array();
foreach ($tl_lessons as $n => $l) {
    $t = $theory_topics[$n];
    $tl_cards[] = $el('div', 'col', $t['title'], array(
        $el('article', 'card h-100 shadow-sm pdr-lift', lang('Lesson Card'), array(
            $el('div', 'card-body d-flex gap-3 p-3', lang('Card Body'), array(
                $tl_sign($t),
                $el('div', '', lang('Text'), array(
                    $para(sprintf(lang('Lesson %1$d · %2$d min'), $n + 1, $l['minutes']), 'small text-body-secondary mb-1'),
                    $el('h3', 'h6 fw-bold position-static mb-1', lang('Lesson Title'), array(
                        $link($t['title'], '{{page:theory_' . $l['key'] . '}}', 'stretched-link link-body-emphasis text-decoration-none'),
                    )),
                    $para($t['text'], 'small text-body-secondary mb-0'),
                )),
            )),
        )),
    ));
}
$theory_pages[] = array(
    'key'              => 'theory_course',
    'name'             => lang('theory-lessons'),
    'folder'           => 'theory',
    'title'            => lang('Theory Lessons'),
    'meta_description' => lang('The six topics of the theory test as short lessons to read and tick off at home.'),
    'search'           => false,
    'sitemap'          => false,
    'tree'             => $page(array(
        $page_header(lang('Theory Lessons'), lang('Six topics, six short lessons. Read one an evening, answer its question and mark it as done.'), array(
            $el('div', 'd-flex flex-wrap gap-2 mt-3', lang('Buttons'), array(
                $link(lang('Start the first lesson'), '{{page:theory_' . $tl_lessons[0]['key'] . '}}', 'btn btn-primary px-4'),
                $link(lang('My Theory Lessons'), '{{page:my_theory}}', 'btn btn-outline-secondary px-4'),
            )),
        )),
        $el('section', 'py-5', lang('Classroom'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $tl_block('progress', 'p-4 rounded-4 border border-primary border-2 mb-4', lang('Course Progress'), array(
                            $heading('h2', lang('Your progress'), 'pdr-display h5 mb-3'),
                            $el('div', 'progress mb-2', lang('Bar'), array(
                                $el('div', 'progress-bar', lang('Fill'), array(), array('_attrs' => array($tl_mark('fill')))),
                            ), array('_attrs' => array(
                                $attr('role', 'progressbar'), $attr('aria-label', lang('Course progress')),
                                $attr('aria-valuemin', '0'), $attr('aria-valuemax', '100'), $attr('aria-valuenow', '0'), $tl_mark('bar'),
                            ))),
                            $para(lang('0 of 0 lessons done'), 'small text-body-secondary mb-0', array('_attrs' => array($tl_mark('count')))),
                        )),
                        $tl_block('lessons', 'p-4 rounded-4 bg-body border mb-4', lang('Course Lessons'), array(
                            $heading('h2', lang('Where you are'), 'pdr-display h5 mb-3'),
                            $tl_list('ol', lang('Lesson name')),
                            $link(lang('Continue'), '#', 'btn btn-primary px-4', array($tl_mark('next'), $attr('hidden', '')), array('_label' => lang('Continue'))),
                        )),
                        $el('aside', 'p-4 rounded-4 bg-body-tertiary', lang('Theory Classes'), array(
                            $heading('h2', lang('Learn it in the classroom'), 'pdr-display h5 mb-2'),
                            $para(lang('Our theory teacher runs short evening classes at the main branch, one topic at a time, with questions like the ones in the test.'), 'small text-body-secondary mb-3'),
                            $link(lang('Ask the office for the next date'), '{{page:contact}}', 'btn btn-sm btn-outline-primary'),
                        )),
                    ), '', '4', '', '12', 'order-lg-last'),
                    $col(array(
                        $heading('h2', lang('The lessons'), 'pdr-display h3 mb-3'),
                        $rise($el('div', 'row row-cols-1 row-cols-sm-2 g-3', lang('Lessons'), $tl_cards)),
                    ), '', '8'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);

// ── The lessons ─────────────────────────────────────────────────────────
// A lesson: what to know, a question to answer before its answer opens,
// "Mark as done" and the way on; beside them the topic's sign and the habit
// that helps on the test.
$tl_count = count($tl_lessons);
foreach ($tl_lessons as $n => $l) {
    $t = $theory_topics[$n];
    $next = isset($tl_lessons[$n + 1]) ? $tl_lessons[$n + 1] : null;
    $tl_points = array();
    foreach ($l['points'] as $pn => $text) {
        $tl_points[] = $el('li', 'd-flex align-items-start gap-3 py-3 border-bottom', lang('Point'), array(
            $span((string)($pn + 1), 'pdr-stat fs-4 fw-bold lh-1 text-primary', lang('Step Number')),
            $span($text, '', lang('Text')),
        ));
    }
    $theory_pages[] = array(
        'key'              => 'theory_' . $l['key'],
        'name'             => lang('theory-lessons') . '-' . ($n + 1),
        'folder'           => 'theory',
        'title'            => $t['title'],
        'meta_description' => $t['text'],
        'search'           => false,
        'sitemap'          => false,
        'tree'             => $page(array(
            $page_header($t['title'], $t['text'], array(
                $para(sprintf(lang('Lesson %1$d of %2$d · %3$d min'), $n + 1, $tl_count, $l['minutes']), 'pdr-eyebrow small text-uppercase fw-semibold text-primary mt-3 mb-0'),
            )),
            $el('section', 'py-5', lang('Lesson'), array(
                $container(array($row(array(
                    $col(array(
                        $heading('h2', lang('What to know'), 'pdr-display h3 mb-2'),
                        $rise($el('ol', 'list-unstyled mb-4', lang('Points'), $tl_points)),
                        $el('div', 'accordion mb-4', lang('Check Yourself'), array(
                            $faq(1, $l['question'], $l['answer'], '', 'drv-check'),
                        ), array('id' => 'drv-check')),
                        // "Mark as done" and the line a press brings.
                        $tl_block('done', 'mb-4', lang('Mark as Done'), array(
                            $el('button', 'btn btn-success px-4', lang('Mark as done'), array(), array('text' => lang('Mark as done'), '_attrs' => array(
                                $attr('type', 'button'), $tl_mark('press'), $attr('aria-pressed', 'false'),
                            ))),
                            $para(lang('Lesson done.'), 'small text-body-secondary mt-2 mb-0', array('_attrs' => array($tl_mark('status'), $attr('role', 'status'), $attr('hidden', '')))),
                        )),
                        $el('div', 'd-flex flex-wrap gap-2 pt-4 border-top', lang('Buttons'), array_merge(
                            $next ? array($link(lang('Next lesson'), '{{page:theory_' . $next['key'] . '}}', 'btn btn-primary px-4'))
                                : array($link(lang('Book a Lesson'), '{{page:lesson_request}}', 'btn btn-primary px-4')),
                            array($link(lang('Back to the lessons'), '{{page:theory_course}}', 'btn btn-outline-secondary px-4'))
                        )),
                    ), '', '8'),
                    $col(array(
                        $el('aside', 'p-4 rounded-4 bg-body-tertiary', lang('Tips'), array(
                            $tl_sign($t, 'mb-3'),
                            $heading('h2', lang('For the test'), 'pdr-display h5 mb-2'),
                            $para(lang('Read each question to the end before you choose an answer'), 'small text-body-secondary mb-0'),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'))),
            )),
        ), false),
    );
}

// My Theory Lessons: the learner's courses with their progress, the way
// into the classroom, and how to get in for one who is not enrolled yet.
$theory_pages[] = array(
    'key'     => 'my_theory',
    'name'    => lang('my-theory-lessons'),
    'folder'  => 'registration',
    'title'   => lang('My Theory Lessons'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('My Theory Lessons'), lang('The theory course that comes with your enrolment, and how far you are.')),
        $el('section', 'py-5', lang('Courses'), array(
            $container(array($row(array(
                $col(array(
                    $tl_block('mine', 'p-4 rounded-4 border border-primary border-2 mb-4', lang('My Courses'), array(
                        $heading('h2', lang('Your courses'), 'pdr-display h4 mb-3'),
                        $tl_list('ul', lang('Course name')),
                        $para(lang('You have no courses yet.'), 'text-body-secondary mb-0', array('_attrs' => array($tl_mark('empty'), $attr('hidden', '')))),
                    )),
                    $el('article', 'card shadow-sm', lang('Course Card'), array(
                        $el('div', 'card-body p-4', lang('Card Body'), array(
                            $heading('h2', lang('Theory Lessons'), 'pdr-display h5 mb-2'),
                            $para(lang('Six topics, six short lessons. Read one an evening, answer its question and mark it as done.'), 'text-body-secondary mb-3'),
                            $link(lang('Open the lessons'), '{{page:theory_course}}', 'btn btn-primary px-4'),
                        )),
                    )),
                ), '', '7'),
                $col(array(
                    $el('aside', 'p-4 rounded-4 bg-body-tertiary', lang('How to Get In'), array(
                        $heading('h2', lang('No access yet?'), 'pdr-display h5 mb-2'),
                        $para(lang('The office opens the lessons for your account when your enrolment is confirmed. Already enrolled and still locked out? Write to us.'), 'small text-body-secondary mb-3'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Enrol Now'), '{{page:enrol}}', 'btn btn-sm btn-primary'),
                            $link(lang('Contact Us'), '{{page:contact}}', 'btn btn-sm btn-outline-primary'),
                        )),
                    )),
                ), '', '5'),
            ), '4', '', 'g-lg-5'))),
        )),
    ), false),
);

return array('pages' => $theory_pages, 'widgets' => array());
