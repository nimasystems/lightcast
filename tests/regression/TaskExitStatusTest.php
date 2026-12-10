<?php
/**
 * The exit status of a console task process: lcTaskController::outputViewContents() turns the result of
 * executeTask() into the exit code that cron, Kubernetes Jobs and CI rely on, and says when the task failed.
 * (A falsy result doesn't get this far with the default execute(): it throws, which exits with 1.)
 */

class cTestExitStatusTask extends lcTaskController
{
    public function executeTask()
    {
        return true;
    }

    public function info($message_code, $channel = null)
    {
    }
}

class lcTestExitStatusResponse extends lcConsoleResponse
{
    public $displayed = '';

    public function consoleDisplay($data, $prefixed = true, $return = false)
    {
        if (!$return) {
            $this->displayed .= $data;
        }
    }
}

class lcTestExitStatusRequest
{
    public function getIsSilent()
    {
        return false;
    }
}

/**
 * @param mixed $action_result
 * @return array the exit code, and whether the failure message was displayed
 */
function lc_test_exit_status($action_result)
{
    $task = (new ReflectionClass('cTestExitStatusTask'))->newInstanceWithoutConstructor();
    $response = (new ReflectionClass('lcTestExitStatusResponse'))->newInstanceWithoutConstructor();

    foreach ([
                 [$response, 'lcConsoleResponse', 'request', new lcTestExitStatusRequest()],
                 [$response, 'lcConsoleResponse', 'exit_upon_send', false],
                 [$task, 'lcTaskController', 'response', $response],
                 [$task, 'lcController', 'action_result', $action_result],
             ] as $set) {
        $p = new ReflectionProperty($set[1], $set[2]);
        if (PHP_VERSION_ID < 80100) {
            $p->setAccessible(true);
        }
        $p->setValue($set[0], $set[3]);
    }

    $m = new ReflectionMethod('lcTaskController', 'outputViewContents');
    if (PHP_VERSION_ID < 80100) {
        $m->setAccessible(true);
    }
    $m->invoke($task, $task);

    return [$response->getExitCode(), strpos($response->displayed, 'Task did not finish successfully') !== false];
}

foreach ([
             'true' => [true, 0],
             'a string' => ['done', 0],
             'an array' => [[1], 0],
             'null' => [null, 0],
             '0' => [0, 0],
             '0.5' => [0.5, 0],
             'false' => [false, 1],
             '1' => [1, 1],
             '2' => [2, 2],
             'a numeric string' => ['3', 3],
             '255' => [255, 255],
             '256 (not an exit code)' => [256, 1],
             '-1 (not an exit code)' => [-1, 1],
         ] as $label => $case) {
    lc_assert_same('task result ' . $label . ': exit code ' . $case[1] . ($case[1] ? ' and the message' : ', no message'),
        [$case[1], $case[1] !== 0], lc_test_exit_status($case[0]));
}
