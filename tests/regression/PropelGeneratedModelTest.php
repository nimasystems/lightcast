<?php
/**
 * Propel models generated with the Lightcast builders and build properties, with the common behaviors,
 * are generated and used (save, find, getters with the default date/time formats, update, delete,
 * behaviors) without a single error, warning or deprecation: the generator itself (behaviors, builders)
 * and the code it emits into the host's om/ classes (no dynamic properties, no deprecated calls).
 *
 * Runs in a separate process (php8/build_model.php): the generated classes are eval()'d.
 */

$cmd = escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=0 '
    . escapeshellarg(__DIR__ . DS . 'php8' . DS . 'build_model.php') . ' 2>&1';
$output = (string)shell_exec($cmd);
$result = json_decode($output, true);

lc_assert_true('the model build process reported its result', is_array($result));

if (is_array($result)) {
    lc_assert_same('generated models: the expected results', [], $result['failures']);
    lc_assert_same('generated models: errors, warnings and deprecations', [], $result['errors']);
} else {
    echo '       output: ' . substr($output, 0, 2000) . "\n";
}
