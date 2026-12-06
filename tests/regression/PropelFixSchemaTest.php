<?php
/**
 * Tasks\Propel::fixSchema() drops schema.xml tables that getDbModels() does not list. It did so silently;
 * it now warns (log and console) for each dropped table.
 */

require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/Propel.php';
require_once ROOT . DS . 'source/3rdparty/propel/runtime/lib/util/PropelDateTime.php';
require_once ROOT . DS . 'source' . DS . 'libs' . DS . 'database' . DS . 'propel' . DS . 'lcPropel.class.php';
require_once ROOT . DS . 'source' . DS . 'assets' . DS . 'Tasks' . DS . 'Propel.php';

class tTestPropel extends Lightcast\Assets\Tasks\Propel
{
    public $out = [];

    public function warning($message_code, $channel = null)
    {
        $this->out[] = 'log: ' . $message_code;
    }

    public function consoleDisplay($data, $prefixed = true, $return = false)
    {
        $this->out[] = 'console: ' . $data;
    }
}

$file = tempnam(sys_get_temp_dir(), 'lcschema') . '.xml';
file_put_contents($file, '<?xml version="1.0"?><database name="propel"><table name="member"/><table name="forgotten"/></database>');

$task = (new ReflectionClass('tTestPropel'))->newInstanceWithoutConstructor();
$fix = new ReflectionMethod('Lightcast\Assets\Tasks\Propel', 'fixSchema');
if (PHP_VERSION_ID < 80100) {
    $fix->setAccessible(true);
}
$fix->invoke($task, $file, [], ['Member']);

$xml = file_get_contents($file);
unlink($file);

lc_assert_true('listed table kept', strpos($xml, 'name="member"') !== false);
lc_assert_true('unlisted table removed (unchanged behaviour)', strpos($xml, 'name="forgotten"') === false);
lc_assert_same('one log warning and one console warning', 2, count($task->out));
lc_assert_true('the warning names the table', strpos($task->out[0], "'forgotten'") !== false);
