<?php
/**
 * Framework code doesn't pass null to internal functions that take a string or int (deprecated since
 * PHP 8.1): lcUnicode's string functions with the default offset, and the request's HTTP_BASE when there
 * is no Host header (console). The results are unchanged.
 */

$errors = [];
set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

lc_assert_same('lcUnicode::strpos() with the default offset', 3, lcUnicode::strpos('абвг', 'г'));
lc_assert_same('lcUnicode::stripos() with the default offset', 1, lcUnicode::stripos('абвг', 'Б'));
lc_assert_same('lcUnicode::strripos() with the default offset', 2, lcUnicode::strripos('абаб', 'А'));

$saved_server = $_SERVER;
$init = new ReflectionMethod('lcRequest', 'initializeEnvironment');
if (PHP_VERSION_ID < 80100) {
    $init->setAccessible(true);
}

unset($_SERVER['HTTP_HOST']);
$r = new lcWebRequest();
$init->invoke($r);
lc_assert_same('HTTP_BASE without a Host header', '', $r->env('HTTP_BASE'));

$_SERVER['HTTP_HOST'] = 'www.example.com';
$r = new lcWebRequest();
$init->invoke($r);
lc_assert_same('HTTP_BASE with a Host header', '.example.com', $r->env('HTTP_BASE'));

$_SERVER = $saved_server;
restore_error_handler();

lc_assert_same('no deprecation or warning', [], $errors);
