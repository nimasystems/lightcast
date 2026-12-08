<?php
/**
 * lcErrorHandler sends its error response without a warning on PHP 8.5 when settings.exception_http_header
 * has already sent a raw "HTTP/..." status line. PHP 8.5 warns that http_response_code() has no effect after
 * such a header (it had none before either); in debug mode that warning turned the error page into a fatal
 * error. The raw status line still decides the status, as before.
 *
 * Runs in a separate process (php8/error_response.php): sendResponse() exits.
 */

$cmd = escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=1 '
    . escapeshellarg(__DIR__ . DS . 'php8' . DS . 'error_response.php') . ' 2>&1';
$output = (string)shell_exec($cmd);
$lines = explode("\n", trim($output));
$errors = json_decode((string)end($lines), true);

lc_assert_true('the error response process reported its result', is_array($errors));
lc_assert_true('the error page content is sent', strpos($output, 'error page') === 0);
lc_assert_same('error response after a raw status header: no warning', [], $errors);
