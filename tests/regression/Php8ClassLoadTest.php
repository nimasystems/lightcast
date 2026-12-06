<?php
/**
 * Every framework class, the Propel runtime and generator classes and the lcPropel build helpers load on
 * this PHP version without a single error, warning or deprecation (PHP 8: return types of internal
 * interface methods, Serializable, dynamic property declarations, final private methods, removed
 * functions, signature changes that are fatal).
 *
 * The classes are loaded in a separate process (php8/load_classes.php), so a fatal error is reported
 * instead of stopping the suite. Classes that need an extension this PHP doesn't have are skipped.
 */

$cmd = escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=0 '
    . escapeshellarg(__DIR__ . DS . 'php8' . DS . 'load_classes.php') . ' 2>&1';
$output = (string)shell_exec($cmd);
$result = json_decode($output, true);

lc_assert_true('the class loader process reported its result', is_array($result));

if (is_array($result)) {
    lc_assert_same('errors, warnings and deprecations while loading every class', [], $result['errors']);

    if ($result['skipped']) {
        echo '       skipped (missing extension): ' . implode(', ', $result['skipped']) . "\n";
    }
} else {
    echo '       output: ' . $output . "\n";
}
