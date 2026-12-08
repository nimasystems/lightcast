<?php
/**
 * lcDateTime::strftime() gives the same output on PHP 8.1+, where strftime() is deprecated (a deprecation
 * is an lcPHPException in debug mode).
 */

$errors = [];
set_error_handler(function ($no, $message) use (&$errors) {
    if (error_reporting() & $no) {
        $errors[] = $message;
    }
    return true;
});

$saved_tz = date_default_timezone_get();
date_default_timezone_set('UTC');
lc_assert_same('lcDateTime::strftime()', '2026-01-02 03:04:05', lcDateTime::strftime('%Y-%m-%d %H:%M:%S', gmmktime(3, 4, 5, 1, 2, 2026)));
date_default_timezone_set($saved_tz);

restore_error_handler();
lc_assert_same('no deprecation or warning', [], $errors);
