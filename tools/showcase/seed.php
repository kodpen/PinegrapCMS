<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Fills a development site with sample content for README and promotion
 * screenshots: an English-speaking team that sells around the world, a
 * catalogue that is not tied to one trade, fourteen months of orders and
 * visits, forms, comments, chats, and a Workspace with channels, tasks,
 * tables, flows, canvases, notes and a guest room. The panel language is
 * switched to English.
 *
 * Every section runs once: what it wrote is kept in
 * pinegrap/data/showcase_seed.json and a second run skips it. The section
 * "fresh" is the exception: it adds the last hours' orders, visits and panel
 * activity, so it is run again right before the pictures are taken.
 *
 * Writes to the database named in pinegrap/data/config.php. A site whose
 * hostname is not a development one (localhost, 127.0.0.1, *.test, *.local,
 * dev.*) is refused unless PG_SHOWCASE_SEED_ANY_SITE=1 is set.
 *
 * Usage:  php tools/showcase/seed.php [--pinegrap=<dir>] [--only=a,b] [--list]
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

$sc_options = array('pinegrap' => dirname(__DIR__, 2) . '/pinegrap', 'only' => '', 'list' => false);

foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--list') {
        $sc_options['list'] = true;
    } elseif (preg_match('/^--(pinegrap|only)=(.+)$/', $argument, $match)) {
        $sc_options[$match[1]] = $match[2];
    } else {
        fwrite(STDERR, "Unknown argument: " . $argument . "\n");
        exit(1);
    }
}

// The sections in the order they run; each is a function sc_section_<name>()
// in one of the files beside this one.
$sc_sections = array(
    'settings'  => 'Panel language English',
    'team'      => 'Five team members beside the administrator',
    'catalogue' => 'Product groups and products',
    'orders'    => 'Customers and fourteen months of orders',
    'visitors'  => 'Visits, hourly figures and read pages',
    'site'      => 'Comments, chats, site searches, missing addresses, firewall log',
    'workspace' => 'Departments, channels, messages, tasks, plan, notes, a guest room',
    'worktools' => 'Workspace tables, flows, canvases, approvals, time entries',
    'erp'       => 'Tills, invoices of the last weeks with their payments, expenses',
    'fresh'     => 'The last hours: orders, visits, people on the site, panel activity (runs every time)',
);

if ($sc_options['list']) {
    foreach ($sc_sections as $name => $text) {
        print str_pad($name, 11) . $text . "\n";
    }
    exit;
}

if (!is_file($sc_options['pinegrap'] . '/init.php')) {
    fwrite(STDERR, "No init.php in " . $sc_options['pinegrap'] . ": name the site's pinegrap folder with --pinegrap=<dir>.\n");
    exit(1);
}

// The run changes directory below and starts itself again after the settings
// section: a relative folder would then be looked for in the wrong place.
$sc_options['pinegrap'] = realpath($sc_options['pinegrap']);

// Started like job.php, without HTTP_HOST: init.php then takes the run for a
// scheduled one and reads the hostname and path from the site's settings.
chdir($sc_options['pinegrap']);
unset($_SERVER['HTTP_HOST']);
require './init.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';

require __DIR__ . '/helpers.php';
require __DIR__ . '/data.php';
require __DIR__ . '/shop.php';
require __DIR__ . '/traffic.php';
require __DIR__ . '/workspace.php';
require __DIR__ . '/worktools.php';
require __DIR__ . '/erp.php';

$sc_host = strtolower((string) db_value("SELECT hostname FROM config LIMIT 1"));
$sc_host = preg_replace('/:[0-9]+$/', '', $sc_host);
$sc_dev_host = in_array($sc_host, array('localhost', '127.0.0.1', '::1'), true)
    || (substr($sc_host, -5) === '.test') || (substr($sc_host, -6) === '.local')
    || (strpos($sc_host, 'dev.') === 0);

if (!$sc_dev_host && (getenv('PG_SHOWCASE_SEED_ANY_SITE') !== '1')) {
    fwrite(STDERR, 'Refusing to seed ' . $sc_host . ": not a development hostname (set PG_SHOWCASE_SEED_ANY_SITE=1 to override).\n");
    exit(1);
}

set_time_limit(0);
mt_srand(20261203);

$sc_only = array_filter(array_map('trim', explode(',', (string) $sc_options['only'])));

foreach ($sc_only as $name) {
    if (!isset($sc_sections[$name])) {
        fwrite(STDERR, "Unknown section: " . $name . " (see --list)\n");
        exit(1);
    }
}

// A section can also end the process itself: a fatal error, or an exit() in
// the product code it calls, which may carry the exit code 0 and print
// nothing. The name of the section at work is kept here until it is through.
$sc_running = '';

register_shutdown_function(function () {
    global $sc_running;

    if ($sc_running === '') {
        return;
    }

    $error = error_get_last();

    if (is_array($error) && in_array($error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR), true)) {
        fwrite(STDERR, $error['message'] . ' in ' . $error['file'] . ':' . $error['line'] . "\n");
    }

    fwrite(STDERR, '[' . $sc_running . "] stopped before its end: the sections after it did not run\n");
    exit(1);
});

sc_say('Site: ' . $sc_host . ' · database ' . DB_DATABASE);

foreach ($sc_sections as $name => $text) {
    if ($sc_only && !in_array($name, $sc_only, true)) {
        continue;
    }

    if (($name !== 'fresh') && sc_state_get('done.' . $name)) {
        sc_say('[' . $name . '] already run, skipped');
        continue;
    }

    sc_say('[' . $name . '] ' . $text);

    $sc_running = $name;
    $result = call_user_func('sc_section_' . $name);

    if ($result === false) {
        $sc_running = '';
        fwrite(STDERR, '[' . $name . "] stopped: see the line above\n");
        exit(1);
    }

    sc_state_set('done.' . $name, time());

    // Without its mark the settings section would run, and start the run
    // again, without end.
    if (!sc_state_get('done.' . $name)) {
        $sc_running = '';
        fwrite(STDERR, '[' . $name . '] stopped: the state file in ' . $sc_options['pinegrap'] . "/data cannot be written\n");
        exit(1);
    }

    // The panel's language is read once per process: the sections after a
    // change of it run in a new one, so the module's own texts (starter
    // tables, system lines) come out in the new language.
    if ($name === 'settings') {
        $sc_command = array(PHP_BINARY, __FILE__, '--pinegrap=' . $sc_options['pinegrap']);

        if ($sc_options['only'] !== '') {
            $sc_command[] = '--only=' . $sc_options['only'];
        }

        $sc_code = 1;
        passthru(implode(' ', array_map('escapeshellarg', $sc_command)), $sc_code);
        $sc_running = '';

        if ($sc_code !== 0) {
            fwrite(STDERR, 'The run started again after [settings] ended with exit code ' . $sc_code . ".\n");
        }

        exit($sc_code);
    }

    $sc_running = '';
}

sc_say('Done.');
