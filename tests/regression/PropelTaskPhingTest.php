<?php
/**
 * The propel task's Phing run (propel models, sql, ...) finishes on PHP 8. OutputStream::close() closes the
 * streams, and the task then called @fclose() on them again: a warning on PHP 7.4 (silenced), a TypeError on
 * PHP 8 that "@" doesn't stop, so every propel command failed after Phing had run.
 *
 * Runs in a separate process (php8/propel_task.php): Phing keeps global state.
 */

$cmd = escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=0 '
    . escapeshellarg(__DIR__ . DS . 'php8' . DS . 'propel_task.php') . ' 2>&1';
$output = (string)shell_exec($cmd);
$lines = explode("\n", trim($output));
$result = json_decode((string)end($lines), true);

lc_assert_true('the propel task process reported its result', is_array($result));

if (is_array($result)) {
    lc_assert_same('propel task: phingExecute() throws nothing', null, $result['error']);
    lc_assert_same('propel task: phingExecute() succeeds', true, $result['result']);
    lc_assert_same('propel task: the om target wrote the models', [
        'classes/models/LcTestItem.php',
        'classes/models/LcTestItemPeer.php',
        'classes/models/LcTestItemQuery.php',
        'classes/models/map/LcTestItemTableMap.php',
        'classes/models/om/BaseLcTestItem.php',
        'classes/models/om/BaseLcTestItemPeer.php',
        'classes/models/om/BaseLcTestItemQuery.php',
    ], $result['models']);
} else {
    echo '       output: ' . substr($output, 0, 2000) . "\n";
}
