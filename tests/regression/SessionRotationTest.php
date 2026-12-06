<?php
/**
 * lcStorage::regenerateId(): a new session id, the data kept, the old id dropped, an event sent.
 */

// plugins override regenerateId() without parameters; the base method must stay parameter-less
$m = new ReflectionMethod('lcStorage', 'regenerateId');
lc_assert_same('lcStorage::regenerateId() takes no parameters (plugin overrides stay compatible)', 0, $m->getNumberOfParameters());

$dir = sys_get_temp_dir() . '/lc_sess_' . getmypid();
@mkdir($dir);
ini_set('session.save_path', $dir);
ini_set('session.use_cookies', '0');
session_start();
$_SESSION = [];

$storage = (new ReflectionClass('lcSessionStorage'))->newInstanceWithoutConstructor();
$set = function ($obj, $class, $name, $value) {
    $p = new ReflectionProperty($class, $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($obj, $value);
};
$get = function ($obj, $class, $name) {
    $p = new ReflectionProperty($class, $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    return $p->getValue($obj);
};

$old_id = session_id();
$set($storage, 'lcSessionStorage', 'session_id', $old_id);
$set($storage, 'lcSessionStorage', 'storage', ['cart' => ['items' => 3]]);

class lcTestSessionEventListener extends lcObj
{
    public $events = [];

    public function onChanged(lcEvent $event)
    {
        $this->events[] = $event->getParams();
    }
}

$listener = new lcTestSessionEventListener();
$dispatcher = new lcEventDispatcher();
$dispatcher->connect('storage.session_id_changed', $listener, 'onChanged');
$set($storage, 'lcSysObj', 'event_dispatcher', $dispatcher);

lc_assert_true('regenerateId() succeeds', $storage->regenerateId());
lc_assert_true('the session id changed', $storage->getSessionId() !== $old_id && $storage->getSessionId() === session_id());
lc_assert_same('the data is kept', ['cart' => ['items' => 3]], $get($storage, 'lcSessionStorage', 'storage'));
lc_assert_same('storage.session_id_changed sent with both ids',
    [['old_session_id' => $old_id, 'session_id' => session_id()]], $listener->events);

session_write_close();
lc_assert_true('the old session file is deleted', !file_exists($dir . '/sess_' . $old_id));
lc_assert_same('no active session: false', false, $storage->regenerateId());
array_map('unlink', glob($dir . '/*'));
@rmdir($dir);
