<?php
/**
 * Helper for NullArgumentPhp85Test (run in its own process: lcWebResponse::sendChunkedStream() exits).
 *
 * Streams a file with a stream context, as hosts pass one for remote files, and prints the PHP errors raised
 * as a JSON list on the last line.
 */

require dirname(__DIR__, 2) . '/security/bootstrap.php';

$GLOBALS['lc_test_errors'] = [];
set_error_handler(function ($no, $message, $file, $line) {
    $GLOBALS['lc_test_errors'][] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

$file = tempnam(sys_get_temp_dir(), 'lc_stream');
file_put_contents($file, 'streamed body');

register_shutdown_function(function () use ($file) {
    unlink($file);
    echo "\n" . json_encode($GLOBALS['lc_test_errors']);
});

$response = (new ReflectionClass('lcWebResponse'))->newInstanceWithoutConstructor();
$response->sendChunkedStream($file, null, ['stream_context' => stream_context_create()]);
