<?php
/**
 * The vendored Browser class (loaded by boot/bootstrap.php) is initialised by its constructor on PHP 8 too:
 * its PHP 4 style constructor (a method named after the class) is a plain method there, so
 * new Browser($user_agent) detected nothing. On PHP 7.4 that constructor was a deprecation at load.
 */

$errors = [];
set_error_handler(function ($no, $message) use (&$errors) {
    if (error_reporting() & $no) {
        $errors[] = $message;
    }
    return true;
});
require_once ROOT . DS . 'source' . DS . '3rdparty' . DS . 'browser_detection' . DS . 'Browser.php';
restore_error_handler();

lc_assert_same('Browser loads without a deprecation', [], $errors);

$browser = new Browser('Mozilla/5.0 (X11; Linux x86_64; rv:120.0) Gecko/20100101 Firefox/120.0');
lc_assert_same('the user agent passed to the constructor is detected', [Browser::BROWSER_FIREFOX, '120.0', Browser::PLATFORM_LINUX],
    [$browser->getBrowser(), $browser->getVersion(), $browser->getPlatform()]);
