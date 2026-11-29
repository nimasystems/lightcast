<?php
/**
 * Runs every regression check under tests/ (security/ and regression/); exit code 1 if any fails.
 *
 * Run it with the production PHP version (7.4): `php tests/run.php`.
 */
require __DIR__ . '/security/bootstrap.php';

// buffer the output so checks that need headers unsent (sessions, cookies) can run
ob_start();

foreach (glob(__DIR__ . '/*/*Test.php') as $test) {
    echo basename(dirname($test)) . '/' . basename($test) . "\n";
    require $test;
}

echo "\n" . $GLOBALS['lc_test_count'] . ' checks, ' . $GLOBALS['lc_test_failures'] . " failed\n";
exit($GLOBALS['lc_test_failures'] ? 1 : 0);
