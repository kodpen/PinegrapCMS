<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// This file is a view partial. It is required from a page that has already run
// init.php and it depends on the constants and variables that bootstrap sets up.
// Requested directly over the web it runs with none of them and dies on the first
// constant it touches -- which is exactly how it turned up in the error log.
if (!defined('PG_INIT_LOADED')) {
    http_response_code(403);
    exit;
}
?>

<nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body">
    <div class="container-fluid">
        <span class="navbar-text me-auto" ><?=lang(array('string'=>'Site Info' ))?></span>
        <ul class="navbar-nav ms-auto">
            <li class="nav-item pg-menu-wrap no-popover"  title="<?=lang('Software Theme')?>">
                <button class="nav-link nav-link-sm position-relative pg-menu-caret d-none" data-bs-toggle="menu" data-bs-placement="bottom-end" id="bd-theme" type="button"><span class="bi bi-circle-half"></span></button>
                <ul aria-labelledby="bd-theme" class="menu shadow pg-menu-end p-1 bg-body backdrop mt-nav-link-sm border-dropdown-menu" data-bs-popper="static" style="--bs-menu-min-width: 8rem;">
                    <li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center" data-bs-theme-value="light" type="button"><i class="bi bi-sun-fill m-3"></i><?=lang('Light')?></button></li>
                    <li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center active" data-bs-theme-value="dark" type="button"><i class="bi bi-moon-stars-fill m-3"></i><?=lang('Dark')?></button></li>
                    <li><button class="menu-item pg-menu-item-sm rounded-4 p-0 my-1 d-flex align-items-center" data-bs-theme-value="auto" type="button"><i class="bi bi-circle-half m-3"></i><?=lang('Auto')?></button></li>
                </ul>
            </li>
            <li class="nav-item">
                <button title="<?=lang(array('string'=>'Close' ))?>" type="button" class="nav-link nav-link-sm position-relative no-popover" onclick="window.close()" aria-label="<?=h(lang('Close'))?>">
                    <span class="bi bi-x-lg"></span>
                </button>
            </li>
        </ul>
    </div>
</nav>
<main class="container">
    <div class="site_info row row-cols-1 md:row-cols-2 g-7 my-7">
        <div class="col">
            <div class="card my-7 h-100">
                <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
                    <?=lang('General')?>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 my-3">
                            <dl>
                                <dt><?=lang('Hostname')?></dt>
                                <dd> <?=h(HOSTNAME_SETTING)?> </dd>
                                <dt><?=lang('Hosted')?></dt>
                                <dd> <?php if (we_host()): ?> <?=lang('Yes')?> <?php else: ?> <?=lang('No')?> <?php endif ?> </dd>
                                <dt><?=lang('Website IP Address')?></dt>
                                <dd> <?=h($_SERVER['SERVER_ADDR'] ?? ($_SERVER['LOCAL_ADDR'] ?? ''))?> </dd>
                                <dt><?=lang('Secure Mode')?></dt>
                                <dd> <?php if (URL_SCHEME == 'https://'): ?> <?=lang('On')?> <?php else: ?> <?=lang('Off')?> <?php endif ?> </dd>
                                <dt><?=lang('Version')?></dt>
                                <dd> <?=h(VERSION)?> <?=h(EDITION)?> </dd>
                                <dt><?=lang('Disk Usage')?> (<?=lang('Files')?>)</dt>
                                <dd> <?=h(convert_bytes_to_string($disk_usage, 2))?> </dd>
                                <?php if ($storage_usage['stored_files'] > 0): ?>
                                <dt><?=lang('Object Storage')?> (<?=lang('Files')?>)</dt>
                                <dd> <?=h(lang(array('string' => '{var:1} in {var:2}', 'vars' => array(convert_bytes_to_string($storage_usage['stored_bytes'], 2), ($storage_name !== '') ? $storage_name : lang('Object Storage')))))?> </dd>
                                <?php endif ?>
                                <dt><?=lang('Disk Usage')?> (<?=lang('Backups')?>)</dt>
                                <dd> <?=h(convert_bytes_to_string(folderSize('data/backups'), 2))?> </dd>
                                <dt><?=lang('Private Label')?></dt>
                                <dd> <?php if (PRIVATE_LABEL): ?> <?=lang('On')?> <?php else: ?> <?=lang('Off')?> <?php endif ?> </dd>
                                <dt><?=lang('Environment')?></dt>
                                <dd> <?php if (pg_development_mode()): ?> <?=lang('development')?> <?php else: ?> <?=lang('production')?> <?php endif ?> </dd>
                                <dt><?=lang('Email Campaign Job')?></dt>
                                <dd> <?php if (email_campaign_job_enabled()): ?> <?=lang('On')?> <?php else: ?> <?=lang('Off')?> <?php endif ?> </dd>
                                
                            </dl>
                        </div>
                    </div>
                </div>
            </div> 
        </div>
        <div class="col">
            <div class="card my-7 h-100">
                <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
                    <?=lang('Server')?>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 my-3">
                           
                            <dl>
                                <dt><?=lang('PHP Version')?></dt>
                                <dd> <?=h(phpversion())?> </dd>
                                <dt><?=lang('MySQL Version')?></dt>
                                <dd> <?=h(db("SELECT VERSION()"))?> </dd>
                                <dt><?=lang('System')?></dt>
                                <dd> <?=h(php_uname())?> </dd>
                                <dt><?=lang('Operating System')?></dt>
                                <dd> 
                                    <?php if (defined('PHP_OS_FAMILY')): ?> 
                                        <?=h(PHP_OS_FAMILY) // phpcs:ignore PHPCompatibility.Constants.NewConstants.php_os_familyFound -- guarded by defined() above ?> 
                                    <?php else:?> 
                                        <?=h(PHP_OS)?> 
                                    <?php endif; ?> 
                                </dd>
                                <dt><?=lang('Web Server')?></dt>
                                <dd> <?=h($_SERVER['SERVER_SOFTWARE'])?> </dd>
                                <dt><?=lang('Disabled Functions')?></dt>
                                <dd> <?=h(ini_get('disable_functions'))?> </dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div> 
        </div>
    </div>
    <div class="row my-7">
        <div class="col-12">
            <div class="card my-7">
                <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
                    <?=lang('PHP')?>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 my-3">
                            <?php if (function_exists('phpinfo')): ?>
                            <iframe src="si.php?part=php" title="<?=h(lang('PHP information'))?>" class="bg-1 rounded-4 w-100" onload="resizeIframe(this)"></iframe>
                            <?php else: ?>
                            <p class="pg-text-2 mb-0"><?=h(lang('The server has turned off PHP\'s information page (phpinfo).'))?></p>
                            <?php endif ?>
                        </div>
                    </div>
                </div>
            </div> 
        </div> 
    </div>
</main>