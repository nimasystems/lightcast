<?php
/**
 * Helper for PropelTaskPhingTest (run in its own process: Phing keeps global state and a fatal error must
 * not stop the suite).
 *
 * Runs the propel task's phingExecute() (what "propel models", "propel sql" and the other propel commands
 * run) with the "om" target on a one-table schema and prints a JSON object: "error" is the Throwable the
 * call threw (null if none), "result" what it returned, "models" the generated model files.
 */

error_reporting(-1);
ini_set('display_errors', '0');

define('DS', DIRECTORY_SEPARATOR);
define('ROOT', dirname(__DIR__, 3));
define('DO_DEBUG', false);

$work_dir = sys_get_temp_dir() . DS . 'lc_propel_task_' . getmypid();
$out = ['error' => null, 'result' => null, 'models' => []];

register_shutdown_function(function () use (&$out, $work_dir) {
    $last = error_get_last();

    if ($out['error'] === null && $last && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        $out['error'] = 'fatal: ' . $last['message'];
    }

    if (is_dir($work_dir)) {
        exec('rm -rf ' . escapeshellarg($work_dir));
    }

    echo "\n" . json_encode($out);
});

$libs = ROOT . DS . 'source' . DS . 'libs';
$_lc_class_cache = null;
include ROOT . DS . 'source' . DS . 'assets' . DS . 'misc' . DS . 'autoload' . DS . 'autoload.php';

spl_autoload_register(function ($class) use ($libs) {
    global $_lc_class_cache;

    if (isset($_lc_class_cache[$class]) && is_file($libs . DS . $_lc_class_cache[$class])) {
        require_once $libs . DS . $_lc_class_cache[$class];
    }
});

require_once ROOT . DS . 'source' . DS . 'assets' . DS . 'Tasks' . DS . 'Propel.php';

// what the task reads from the application configuration
class lcTestPropelTaskConfig implements ArrayAccess
{
    private $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return isset($this->data[$offset]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return isset($this->data[$offset]) ? $this->data[$offset] : null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
    }

    public function getRootDir()
    {
        return ROOT;
    }

    public function getThirdPartyDir()
    {
        return ROOT . DS . 'source' . DS . '3rdparty';
    }

    public function getAppRootDir()
    {
        return $GLOBALS['work_dir'] . DS . 'out';
    }

    public function getLogDir()
    {
        return $GLOBALS['work_dir'];
    }

    public function isDebugging()
    {
        return false;
    }
}

class lcTestPropelTaskRequest extends lcConsoleRequest
{
    public function getIsSilent()
    {
        return true;
    }
}

mkdir($work_dir . DS . 'out', 0777, true);
file_put_contents($work_dir . DS . 'schema.xml', '<?xml version="1.0" encoding="UTF-8"?>
<database name="test" defaultIdMethod="native">
  <table name="lc_test_item" phpName="LcTestItem">
    <column name="id" type="INTEGER" primaryKey="true" autoIncrement="true" required="true"/>
    <column name="title" type="VARCHAR" size="100"/>
  </table>
</database>
');

$task = (new ReflectionClass('Lightcast\\Assets\\Tasks\\Propel'))->newInstanceWithoutConstructor();

foreach ([
             'configuration' => new lcTestPropelTaskConfig([
                 'db.databases' => ['primary' => ['datasource' => 'test', 'url' => 'sqlite::memory:']],
                 'db.propel' => ['propel.database' => 'sqlite', 'propel.targetPackage' => 'models'],
             ]),
             'request' => (new ReflectionClass('lcTestPropelTaskRequest'))->newInstanceWithoutConstructor(),
         ] as $name => $value) {
    $p = new ReflectionProperty('Lightcast\\Assets\\Tasks\\Propel', $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($task, $value);
}

set_include_path(get_include_path() . PATH_SEPARATOR . ROOT . DS . 'source' . DS . '3rdparty' . DS . 'propel' . DS . 'generator' . DS . 'lib' .
    PATH_SEPARATOR . ROOT . DS . 'source' . DS . '3rdparty' . DS . 'phing' . DS . 'classes');
$task->includePhing();

$m = new ReflectionMethod('Lightcast\\Assets\\Tasks\\Propel', 'phingExecute');
if (PHP_VERSION_ID < 80100) {
    $m->setAccessible(true);
}

ob_start();

try {
    $out['result'] = $m->invoke($task, 'om', null, null, false, $work_dir . DS);
} catch (Throwable $e) {
    $out['error'] = get_class($e) . ': ' . $e->getMessage();
}

ob_end_clean();

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work_dir . DS . 'out', FilesystemIterator::SKIP_DOTS));

foreach ($it as $file) {
    $out['models'][] = substr($file->getPathname(), strlen($work_dir . DS . 'out') + 1);
}

sort($out['models']);
