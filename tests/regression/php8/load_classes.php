<?php
/**
 * Helper for Php8ClassLoadTest (run in its own process, so a fatal error cannot stop the suite).
 *
 * Loads every class in the framework's autoload class map (framework kernel and Propel runtime), the
 * Propel generator classes and the lcPropel build helpers, and prints a JSON object:
 * "errors" are the PHP errors, warnings and deprecations raised while loading (inheritance-time return
 * type deprecations, Serializable, final private methods, ...), "skipped" are classes that need a PHP
 * extension or library this PHP doesn't have.
 */

error_reporting(-1);
ini_set('display_errors', '0');

define('DS', DIRECTORY_SEPARATOR);
define('ROOT', dirname(__DIR__, 3));

$errors = [];
$skipped = [];
$done = false;

set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    if (!(error_reporting() & $no)) {
        return true; // silenced with @
    }
    $errors[] = $message . ' in ' . substr($file, strlen(ROOT) + 1) . ':' . $line;
    return true;
});

register_shutdown_function(function () use (&$errors, &$skipped, &$done) {
    $last = error_get_last();

    if (!$done && $last) {
        $errors[] = 'fatal: ' . $last['message'] . ' in ' . substr($last['file'], strlen(ROOT) + 1) . ':' . $last['line'];
    }

    echo json_encode(['errors' => $errors, 'skipped' => $skipped]);
});

$libs = ROOT . DS . 'source' . DS . 'libs';
$runtime = ROOT . DS . 'source' . DS . '3rdparty' . DS . 'propel' . DS . 'runtime' . DS . 'lib';
$generator = ROOT . DS . 'source' . DS . '3rdparty' . DS . 'propel' . DS . 'generator' . DS . 'lib';
$phing = ROOT . DS . 'source' . DS . '3rdparty' . DS . 'phing' . DS . 'classes';

// as during a Propel build (phing/Phing.php, generator includes)
set_include_path($generator . PATH_SEPARATOR . $phing . PATH_SEPARATOR . $runtime . PATH_SEPARATOR . get_include_path());

$_lc_class_cache = null;
include ROOT . DS . 'source' . DS . 'assets' . DS . 'misc' . DS . 'autoload' . DS . 'autoload.php';

$files = [];

foreach ((array)$_lc_class_cache as $class => $file) {
    $files[$class] = is_file($libs . DS . $file) ? $libs . DS . $file : $runtime . DS . $file;
}

// the Propel generator (behavior templates are PHP templates, not classes)
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($generator));

foreach ($it as $file) {
    $path = $file->getPathname();

    if (substr($path, -4) === '.php' && strpos($path, DS . 'templates' . DS) === false) {
        $class = substr($file->getFilename(), 0, -4);
        $files += [$class => $path];
    }
}

ksort($files);

// the generator's model classes require each other and only load in their natural order (XMLElement
// requires VendorInfo, which extends it): start from the generator's own entry point, as a build does
require_once $generator . DS . 'util' . DS . 'PropelQuickBuilder.php';

spl_autoload_register(function ($class) use ($files) {
    if (isset($files[$class])) {
        require_once $files[$class];
    }
});

foreach (array_keys($files) as $class) {
    try {
        if (!class_exists($class) && !interface_exists($class) && !trait_exists($class)) {
            $errors[] = 'not declared by its file: ' . $class;
        }
    } catch (Error $e) {
        if (preg_match('/^(Class|Interface) "?([\\\\\w]+)"? not found$/', $e->getMessage(), $m) && !isset($files[$m[2]])) {
            $skipped[] = $class . ' (needs ' . $m[2] . ')';
            continue;
        }

        $errors[] = get_class($e) . ' loading ' . $class . ': ' . $e->getMessage();
    }
}

$done = true;
