<?php
/**
 * Every framework class file is in the committed autoload class map
 * (source/assets/misc/autoload/autoload.php).
 *
 * Production loads framework classes only from that map; it is rebuilt only when DO_DEBUG is on. A class
 * added without a map entry works in development and the tests, and is "class not found" in production.
 */

$map_file = ROOT . DS . 'source' . DS . 'assets' . DS . 'misc' . DS . 'autoload' . DS . 'autoload.php';
$_lc_class_cache = null;
include $map_file;
$map = (array)$_lc_class_cache;

// loaded with an explicit require instead (lcPropel.class.php, boot/bootstrap.php)
$required_explicitly = ['database/propel/lcPropelDateTime.class.php', 'utils/UtcDateTime.class.php'];

// a file may declare a class whose name differs from the file name, so compare paths
$mapped = array_flip(array_values($map));
$missing = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . DS . 'source' . DS . 'libs'));

foreach ($it as $file) {
    $rel = substr($file->getPathname(), strlen(ROOT . DS . 'source' . DS . 'libs' . DS));

    if (substr($rel, -10) === '.class.php' && !isset($mapped[$rel]) && !in_array($rel, $required_explicitly, true)) {
        $missing[] = $rel;
    }
}

sort($missing);
lc_assert_same('class files missing from the autoload map', [], $missing);
