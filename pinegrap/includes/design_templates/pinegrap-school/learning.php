<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Private School", its home learning: a short course a
 * child follows at home with a parent (Reading at Home), its classroom and
 * its lessons in the template's own learning folder, and My Learning, the
 * signed-in member's courses. Included after parts.php in the same scope;
 * returns array('pages' => ..., 'widgets' => ...).
 *
 * The pages carry the palette's Courses blocks (the member's progress, each
 * lesson's state with Continue, "Mark as done" and the member's courses),
 * drawn with their structure, classes and data-pg-course marks. Each block
 * is hidden: assets/js/pg_course.js, added while Site Settings › Features ›
 * Courses is on (Publish switches it on, 'features'), fills and shows it
 * once the course is set up on the Courses screen with the learning folder,
 * the classroom page and the lessons. Until then the blocks stay hidden and
 * the pages read as plain pages. A family gets in by the learning folder,
 * which the school grants to the parent's account.
 *
 * The helpers of this file are named hl_…, so they never take the place
 * of a helper another page file of the folder defines in the same scope.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$learning_pages = array();

// The course: its name, a sentence, and its lessons in order, each with
// what the family does and how long it takes.
$hl_course = array(
    'title'   => lang('Reading at Home'),
    'summary' => lang('Three short lessons a child and a parent follow together at home, to make reading a daily habit.'),
    'lessons' => array(
        array('key' => 'choose', 'title' => lang('Choosing a book together'), 'minutes' => 15,
              'text' => lang('Visit the class library shelf or your local library and let your child choose. A book they picked is a book they want to finish.'),
              'steps' => array(lang('Look at the cover and guess the story'), lang('Read the first page aloud together'), lang('Keep the book by the bed'))),
        array('key' => 'aloud', 'title' => lang('Ten minutes aloud'), 'minutes' => 10,
              'text' => lang('Read aloud for ten minutes, taking turns page by page. Stop before your child is tired, in the middle of something exciting.'),
              'steps' => array(lang('Choose a quiet time of day'), lang('Take turns, a page each'), lang('Stop at an exciting moment'))),
        array('key' => 'talk', 'title' => lang('Talking about the story'), 'minutes' => 10,
              'text' => lang('Ask what happened, what a character felt and what might come next. There is no wrong answer; the talk is the lesson.'),
              'steps' => array(lang('Ask what happened today'), lang('Ask how a character felt'), lang('Guess together what comes next'))),
    ),
);

// The motion of the learning pages, node interactions played by pg_fx
// (reduced motion is honoured there): a part fading in on view, a list
// whose items rise one after another.
$hl_fade = array('effect' => 'fade', 'trigger' => 'view', 'duration' => 700);
$hl_rise = array('effect' => 'slide-up', 'trigger' => 'view', 'stagger' => 100);

// ── The course blocks ───────────────────────────────────────────────────
// A mark pg_course.js reads, and a block's hidden root.
$hl_mark = function ($name = '', $value = '') use ($attr) {
    return $attr('data-pg-course' . ($name !== '' ? '-' . $name : ''), $value);
};
$hl_block = function ($kind, $class, $name, $children) use ($el, $attr, $hl_mark) {
    return $el('section', $class, $name, $children, array('_attrs' => array($hl_mark('', $kind), $attr('hidden', ''))));
};
// A list whose first item is the row the script copies per lesson or
// course: the name as a link and the state badge. The script hides that
// item, so it carries no display utility (a d-* class would beat
// [hidden]); its inner line lays the row out.
$hl_list = function ($tag, $row_name) use ($el, $link, $span, $hl_mark) {
    return $el($tag, 'list-group mb-3', lang('List'), array(
        $el('li', 'list-group-item', lang('Row'), array(
            $el('div', 'd-flex flex-wrap justify-content-between align-items-center column-gap-3 row-gap-1', lang('Line'), array(
                $link($row_name, '#', 'link-body-emphasis', array($hl_mark('link')), array('_label' => lang('Name'))),
                $span(lang('Open'), 'badge rounded-pill text-bg-primary', lang('State'), array('_attrs' => array($hl_mark('state')))),
            )),
        ), array('_attrs' => array($hl_mark('item')))),
    ), array('_attrs' => array($hl_mark('list'))));
};
// The bar and "n of m lessons done".
$hl_progress = function ($class, $title_class) use ($el, $heading, $para, $attr, $hl_block, $hl_mark) {
    return $hl_block('progress', $class, lang('Course Progress'), array(
        $heading('h2', lang('Your child\'s progress'), $title_class),
        $el('div', 'progress mb-2', lang('Bar'), array(
            $el('div', 'progress-bar', lang('Fill'), array(), array('_attrs' => array($hl_mark('fill')))),
        ), array('_attrs' => array(
            $attr('role', 'progressbar'), $attr('aria-label', lang('Course progress')),
            $attr('aria-valuemin', '0'), $attr('aria-valuemax', '100'), $attr('aria-valuenow', '0'), $hl_mark('bar'),
        ))),
        $para(lang('0 of 0 lessons done'), 'small text-body-secondary mb-0', array('_attrs' => array($hl_mark('count')))),
    ));
};

// ── Pages ───────────────────────────────────────────────────────────────

// The classroom: the progress and every lesson's state with Continue, and
// beside them the lessons as plain links and how the course works.
$hl_links = array();
foreach ($hl_course['lessons'] as $n => $l) {
    $hl_links[] = $el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-2', $l['title'], array(
        $span((string)($n + 1), 'badge rounded-pill text-bg-primary', lang('Step Number')),
        $span($l['title'], 'flex-grow-1', lang('Lesson Title')),
        $span(sprintf(lang('%d min'), $l['minutes']), 'small text-body-secondary text-nowrap', lang('Length')),
    ), array('href' => '{{page:learning_' . $l['key'] . '}}'));
}
$learning_pages[] = array(
    'key'              => 'learning',
    'name'             => lang('reading-at-home'),
    'folder'           => 'learning',
    'title'            => sprintf(lang('%s: Classroom'), $hl_course['title']),
    'meta_description' => $hl_course['summary'],
    'search'           => false,
    'sitemap'          => false,
    'tree'             => $page(array(
        $page_header($hl_course['title'], $hl_course['summary'], array(
            $el('div', 'd-flex flex-wrap gap-2 mt-3', lang('Buttons'), array(
                $link(lang('Start the first lesson'), '{{page:learning_' . $hl_course['lessons'][0]['key'] . '}}', 'btn btn-primary rounded-pill px-4'),
                $link(lang('My Learning'), '{{page:my_learning}}', 'btn btn-outline-secondary rounded-pill px-4'),
            )),
        )),
        $el('section', 'py-5', lang('Classroom'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', '', lang('Your Place'), array(
                            $hl_progress('p-4 rounded-4 bg-primary-subtle mb-4', 'psh-display h5 mb-3'),
                            $hl_block('lessons', 'p-4 rounded-4 border mb-4', lang('Course Lessons'), array(
                                $heading('h2', lang('The lessons'), 'psh-display h5 mb-3'),
                                $hl_list('ol', lang('Lesson name')),
                                $link(lang('Continue'), '#', 'btn btn-primary rounded-pill px-4', array($hl_mark('next'), $attr('hidden', '')), array('_label' => lang('Continue'))),
                            )),
                        ), array('_fx' => $hl_fade)),
                        $heading('h2', lang('Lessons'), 'psh-display h4 mb-3'),
                        $el('nav', 'list-group', lang('Lessons'), $hl_links, array('_fx' => $hl_rise, '_attrs' => array($attr('aria-label', lang('Lessons'))))),
                    ), '', '7'),
                    $col(array(
                        $el('aside', 'p-4 rounded-4 bg-body-tertiary', lang('How It Works'), array(
                            $heading('h2', lang('How it works'), 'psh-display h5 mb-3'),
                            $check_list(array(
                                lang('One lesson a day, ten to fifteen minutes'),
                                lang('Read it together, then do the three small steps'),
                                lang('Press Mark as done; the class teacher sees how far you are'),
                            )),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);

// A lesson: what the family does, the steps, Mark as done, then the way on.
foreach ($hl_course['lessons'] as $n => $l) {
    $next = isset($hl_course['lessons'][$n + 1]) ? $hl_course['lessons'][$n + 1] : null;
    $steps = array();
    foreach ($l['steps'] as $sn => $t) {
        $steps[] = $el('li', 'd-flex align-items-center gap-3 mb-3', lang('Step'), array(
            $span((string)($sn + 1), 'badge rounded-pill text-bg-primary fs-6', lang('Step Number')),
            $span($t, '', lang('Text')),
        ));
    }
    $learning_pages[] = array(
        'key'              => 'learning_' . $l['key'],
        'name'             => lang('reading-at-home') . '-' . ($n + 1),
        'folder'           => 'learning',
        'title'            => $l['title'],
        'meta_description' => $l['text'],
        'search'           => false,
        'sitemap'          => false,
        'tree'             => $page(array(
            $page_header($l['title'], $l['text'], array(
                $para(sprintf(lang('Lesson %1$d of %2$d · %3$d min'), $n + 1, count($hl_course['lessons']), $l['minutes']), 'psh-eyebrow small text-uppercase fw-semibold text-primary mt-3 mb-0'),
            )),
            $el('section', 'py-5', lang('Lesson'), array(
                $container(array($row(array($col(array(
                    $heading('h2', lang('Today\'s steps'), 'psh-display h4 mb-3'),
                    $el('ol', 'list-unstyled mb-4', lang('Steps'), $steps, array('_fx' => $hl_rise)),
                    // "Mark as done" and the line a press brings.
                    $hl_block('done', 'mb-4', lang('Mark as Done'), array(
                        $el('button', 'btn btn-success rounded-pill px-4', lang('Mark as done'), array(), array('text' => lang('Mark as done'), '_attrs' => array(
                            $attr('type', 'button'), $hl_mark('press'), $attr('aria-pressed', 'false'),
                        ))),
                        $para(lang('Lesson done.'), 'small text-body-secondary mt-2 mb-0', array('_attrs' => array($hl_mark('status'), $attr('role', 'status'), $attr('hidden', '')))),
                    )),
                    $el('div', 'd-flex flex-wrap gap-2 pt-4 border-top', lang('Buttons'), array_merge(
                        $next ? array($link(lang('Next lesson'), '{{page:learning_' . $next['key'] . '}}', 'btn btn-primary rounded-pill px-4')) : array(),
                        array($link(lang('Back to the classroom'), '{{page:learning}}', 'btn btn-outline-secondary rounded-pill px-4'))
                    )),
                ), '', '8'))))),
            )),
        ), false),
    );
}

// My Learning: the member's courses with their progress, and the way into
// the classroom; a family without the learning folder reads how to get in.
$learning_pages[] = array(
    'key'     => 'my_learning',
    'name'    => lang('my-learning'),
    'folder'  => 'registration',
    'title'   => lang('My Learning'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('My Learning'), lang('The home learning courses of your child, with how far you have come.')),
        $el('section', 'py-5', lang('Courses'), array(
            $container(array($row(array(
                $col(array(
                    $hl_block('mine', 'p-4 rounded-4 bg-primary-subtle mb-4', lang('My Courses'), array(
                        $heading('h2', lang('Your courses'), 'psh-display h4 mb-3'),
                        $hl_list('ul', lang('Course name')),
                        $para(lang('You have no courses yet.'), 'text-body-secondary mb-0', array('_attrs' => array($hl_mark('empty'), $attr('hidden', '')))),
                    )),
                    $el('article', 'card border-0 shadow-sm rounded-4 psh-lift', lang('Course Card'), array(
                        $el('div', 'card-body p-4', lang('Card Body'), array(
                            $heading('h2', $hl_course['title'], 'psh-display h5 mb-2'),
                            $para($hl_course['summary'], 'text-body-secondary mb-3'),
                            $link(lang('Open the classroom'), '{{page:learning}}', 'btn btn-primary rounded-pill px-4'),
                        )),
                    ), array('_fx' => $hl_fade)),
                ), '', '7'),
                $col(array(
                    $el('aside', 'p-4 rounded-4 bg-body-tertiary', lang('How to Get In'), array(
                        $heading('h2', lang('No access yet?'), 'psh-display h5 mb-2'),
                        $para(lang('The class teacher opens home learning for your account at the start of term. Write to the school office if the classroom does not open for you.'), 'small text-body-secondary mb-3'),
                        $link(lang('Write to Us'), '{{page:contact}}', 'btn btn-sm btn-outline-primary rounded-pill'),
                    )),
                ), '', '5'),
            ), '4', '', 'g-lg-5'))),
        )),
    ), false),
);

return array('pages' => $learning_pages, 'widgets' => array());
