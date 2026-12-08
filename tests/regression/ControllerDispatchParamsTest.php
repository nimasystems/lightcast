<?php
/**
 * Controller dispatch passes the action params positionally, as PHP 7.4 did. The params are keyed by name
 * ('type', 'request', route params): call_user_func_array() turns string keys into named arguments on PHP 8,
 * so beforeExecute(), the action and afterExecute() threw "Unknown named parameter $type" on every request.
 */

class cTestDispatchWeb extends lcWebController
{
    public $calls = [];

    protected function beforeExecute()
    {
        $this->calls['before'] = func_get_args();
    }

    public function actionShow($a = null, $b = null, $c = null)
    {
        $this->calls['action'] = func_get_args();
        return true;
    }

    protected function afterExecute()
    {
        $this->calls['after'] = func_get_args();
    }
}

class cTestDispatchWs extends lcWebServiceController
{
    public $calls = [];

    public function getDefaultViewInstance()
    {
        return null;
    }

    protected function beforeExecute()
    {
        $this->calls['before'] = func_get_args();
    }

    public function actionShow($a = null, $b = null)
    {
        $this->calls['action'] = func_get_args();
        return true;
    }

    protected function afterExecute()
    {
        $this->calls['after'] = func_get_args();
    }
}

class cTestDispatchTask extends lcTaskController
{
    public $calls = [];

    protected function beforeExecute()
    {
        $this->calls['before'] = func_get_args();
    }

    public function executeTask()
    {
        $this->calls['action'] = func_get_args();
        return true;
    }

    protected function afterExecute()
    {
        $this->calls['after'] = func_get_args();
    }
}

/**
 * @param object $obj
 * @param string $name
 * @param mixed $value
 */
function lc_test_dispatch_set($obj, $name, $value)
{
    $p = new ReflectionProperty($obj, $name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($obj, $value);
}

/**
 * @param lcController $ctrl
 * @param string $action_name
 * @param array $params
 * @return string|null the error, if one was thrown
 */
function lc_test_dispatch_execute($ctrl, $action_name, array $params)
{
    $m = new ReflectionMethod($ctrl, 'execute');
    if (PHP_VERSION_ID < 80100) {
        $m->setAccessible(true);
    }

    try {
        $m->invoke($ctrl, $action_name, $params);
    } catch (Throwable $e) {
        return get_class($e) . ': ' . $e->getMessage();
    }

    return null;
}

// web controller: the view is preset (no default view), the request is a plain web request
$web = (new ReflectionClass('cTestDispatchWeb'))->newInstanceWithoutConstructor();
lc_test_dispatch_set($web, 'view', new lcDataView());
lc_test_dispatch_set($web, 'request', new lcWebRequest());

$err = lc_test_dispatch_execute($web, 'show', ['type' => 'action', 'request' => ['x' => 1], 'id' => '5']);
lc_assert_same('web controller: string-keyed params do not throw', null, $err);
$expected = ['action', ['x' => 1], '5'];
lc_assert_same('web controller: beforeExecute() gets the params positionally', $expected,
    isset($web->calls['before']) ? $web->calls['before'] : null);
lc_assert_same('web controller: the action gets the params positionally', $expected,
    isset($web->calls['action']) ? $web->calls['action'] : null);
lc_assert_same('web controller: afterExecute() gets the params positionally', $expected,
    isset($web->calls['after']) ? $web->calls['after'] : null);

// web service controller: params style (controller.call_style unset)
$ws = (new ReflectionClass('cTestDispatchWs'))->newInstanceWithoutConstructor();
lc_test_dispatch_set($ws, 'configuration', ['controller.call_style' => null]);

$err = lc_test_dispatch_execute($ws, 'show', ['type' => 'action', 'request' => ['x' => 1]]);
lc_assert_same('web service controller: string-keyed params do not throw', null, $err);
$expected = ['action', ['x' => 1]];
lc_assert_same('web service controller: beforeExecute() gets the params positionally', $expected,
    isset($ws->calls['before']) ? $ws->calls['before'] : null);
lc_assert_same('web service controller: the action gets the params positionally', $expected,
    isset($ws->calls['action']) ? $ws->calls['action'] : null);
lc_assert_same('web service controller: afterExecute() gets the params positionally', $expected,
    isset($ws->calls['after']) ? $ws->calls['after'] : null);

// method_params replace the action params
$ws = (new ReflectionClass('cTestDispatchWs'))->newInstanceWithoutConstructor();
lc_test_dispatch_set($ws, 'configuration', ['controller.call_style' => null]);

$err = lc_test_dispatch_execute($ws, 'show', ['method_params' => ['b' => 2, 'a' => 1]]);
lc_assert_same('web service controller: method_params do not throw', null, $err);
lc_assert_same('web service controller: method_params are passed in their own order, not by name', [2, 1],
    isset($ws->calls['action']) ? $ws->calls['action'] : null);

// console task
$task = (new ReflectionClass('cTestDispatchTask'))->newInstanceWithoutConstructor();
lc_test_dispatch_set($task, 'configuration', ['tasks.execution.forbidden' => false]);

$err = lc_test_dispatch_execute($task, 'default', ['type' => 'action', 'request' => ['x' => 1]]);
lc_assert_same('task controller: string-keyed params do not throw', null, $err);
lc_assert_same('task controller: beforeExecute() gets the params positionally', ['action', ['x' => 1]],
    isset($task->calls['before']) ? $task->calls['before'] : null);
lc_assert_same('task controller: executeTask() still gets the params array', [['type' => 'action', 'request' => ['x' => 1]]],
    isset($task->calls['action']) ? $task->calls['action'] : null);
lc_assert_same('task controller: afterExecute() gets the params positionally', ['action', ['x' => 1]],
    isset($task->calls['after']) ? $task->calls['after'] : null);
