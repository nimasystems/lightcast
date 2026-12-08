<?php
/**
 * Helper for ErrorResponseStatusTest (run in its own process: lcErrorHandler::sendResponse() exits).
 *
 * Sends an error response after a raw "HTTP/..." status header (settings.exception_http_header), as the
 * error handler does, and prints the PHP errors raised as a JSON list on the last line.
 */

require dirname(__DIR__, 2) . '/security/bootstrap.php';

if (!defined('PHP_GREATER_EQUAL_54')) {
    define('PHP_GREATER_EQUAL_54', PHP_VERSION_ID >= 50400);
}

$GLOBALS['lc_test_errors'] = [];
set_error_handler(function ($no, $message, $file, $line) {
    if (error_reporting() & $no) {
        $GLOBALS['lc_test_errors'][] = $message . ' in ' . basename($file) . ':' . $line;
    }
    return true;
});

register_shutdown_function(function () {
    echo "\n" . json_encode($GLOBALS['lc_test_errors']);
});

$handler = (new ReflectionClass('lcErrorHandler'))->newInstanceWithoutConstructor();
$send = new ReflectionMethod('lcErrorHandler', 'sendResponse');
if (PHP_VERSION_ID < 80100) {
    $send->setAccessible(true);
}

header('HTTP/1.0 500 Internal Server Error');
$send->invoke($handler, 'error page', 'text/html', 1, 404);
