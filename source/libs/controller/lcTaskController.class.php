<?php

/*
 * Lightcast - A PHP MVC Framework
* Copyright (C) 2005 Nimasystems Ltd
*
* This program is NOT free software; you cannot redistribute and/or modify
* it's sources under any circumstances without the explicit knowledge and
* agreement of the rightful owner of the software - Nimasystems Ltd.
*
* This program is distributed WITHOUT ANY WARRANTY; without even the
* implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR
* PURPOSE.  See the LICENSE.txt file for more information.
*
* You should have received a copy of LICENSE.txt file along with this
* program; if not, write to:
* NIMASYSTEMS LTD
* Plovdiv, Bulgaria
* ZIP Code: 4000
* Address: 95 "Kapitan Raycho" Str.
* E-Mail: info@nimasystems.com
*/

abstract class lcTaskController extends lcController implements iDebuggable
{
    /** @var lcConsoleRequest */
    protected $request;

    /** @var lcConsoleResponse */
    protected $response;

    public function initialize()
    {
        parent::initialize();

        $this->event_dispatcher->connect('app.exception', $this, 'onAppException');
    }

    public function onAppException(lcEvent $event)
    {
        /** @var Exception $exception */
        $exception = isset($event->params['exception']) ? $event->params['exception'] : null;

        // if the exception is a lcControllerNotFoundException then just display the message
        if ($exception instanceof lcControllerNotFoundException) {
            $event->setProcessed(true);
            $this->consoleDisplay('The requested controller action could not be found', false);
            return true;
        }

        // prefetch exceptions and display just the error message if in release mode
        if (!DO_DEBUG) {
            $event->setProcessed(true);
            $this->displayException($exception);
            return true;
        }

        // otherwise let the error handler handle it
        return false;
    }

    public function consoleDisplay($data, $prefixed = true, $return = false)
    {
        $this->response->consoleDisplay($data, $prefixed, $return);
    }

    /**
     * @param Exception|Error $exception
     * @param bool $prefixed
     * @param bool $return
     */
    public function displayException($exception, $prefixed = true, $return = false)
    {
        $data = lcConsolePainter::formatColoredConsoleText($exception->getMessage(), 'red');
        $data .= "\n\n";
        $data .= lcConsolePainter::formatColoredConsoleText($exception->getTraceAsString(), 'yellow');
        $data .= "\n\n";
        $this->err($data);
        $this->consoleDisplay($data, $prefixed, $return);
    }

    /**
     * @return lcView
     */
    public function getDefaultViewInstance()
    {
        return null;
    }

    /**
     * @return lcView
     */
    public function getDefaultLayoutViewInstance()
    {
        // console tasks don't have layouts
        return null;
    }

    public function display($data, $prefixed = true, $return = false)
    {
        $this->info($data);
        $this->consoleDisplay($data, $prefixed, $return);
    }

    public function displayDebug($data, $prefixed = true, $return = false)
    {
        if ($this->configuration->isDebugging()) {
            $this->debug($data);
            $data = lcConsolePainter::formatColoredConsoleText($data, 'gray');
            $this->consoleDisplay($data, $prefixed, $return);
        }
    }

    public function displayWarning($data, $prefixed = true, $return = false)
    {
        $this->warn($data);
        $data = lcConsolePainter::formatColoredConsoleText($data, 'yellow');
        $this->consoleDisplay($data, $prefixed, $return);
    }

    public function getHelpInformation()
    {
        // deprecated - for compatibility
        if (method_exists($this, 'getHelpInfo')) {
            return $this->getHelpInfo();
        }

        $this->consoleDisplay('No help information provided by: \'' . $this->getControllerName() . '\'');
        return false;
    }

    protected function outputViewContents(lcController $controller, $content = null, $content_type = null)
    {
        $action_result = $controller->getActionResult();

        // Exit status of the task process (cron, Kubernetes Jobs and CI rely on it):
        //  - false                    -> 1
        //  - a non-zero number        -> its integer part if that is 1..255, 0 if that is 0 (0.5), otherwise 1
        //  - true, null, 0 and other values -> 0
        // (execute() already throws on a falsy result, which exits through the error handler with 1;
        // this keeps the same contract for controllers that override execute())
        $execute_status = 0;

        if ($action_result === false) {
            $execute_status = 1;
        } else if (is_numeric($action_result) && (int)$action_result != 0) {
            $execute_status = (int)$action_result >= 1 && (int)$action_result <= 255 ? (int)$action_result : 1;
        }

        if ($execute_status !== 0) {
            $this->displayError('Task did not finish successfully (exit ' . $execute_status . ')');
        }

        $response = $this->getResponse();
        $response->setExitCode($execute_status);
        $response->setContent($content);
        $response->sendResponse();
    }

    public function displayError($data, $prefixed = true, $return = false)
    {
        $this->info($data);
        $data = lcConsolePainter::formatColoredConsoleText($data, 'red');
        $this->consoleDisplay($data, $prefixed, $return);
    }

    protected function execute($action_name, array $action_params)
    {
        // tasks.execution.forbidden: true stops every console task (e.g. on a read-only web node)
        if ($this->configuration['tasks.execution.forbidden']) {
            throw new lcTaskException('Task execution is forbidden');
        }

        $this->action_name = $action_name;
        $this->action_params = $action_params;

        $action_exists = $this->actionExists($action_name, $action_params);

        if (!$action_exists) {
            throw new lcActionException('Invalid task - missing execute() method');
        }

        if (DO_DEBUG) {
            $this->debug(sprintf('%-40s %s', 'Execute ' . ($this->parent_plugin ? 'p-' . $this->parent_plugin->getPluginName() . ' :: ' : null) .
                $this->controller_name . '/' . $action_name .
                '(' . $this->action_type . ')', '{' . lcArrays::arrayToString($action_params) . '}'));
        }

        // run before execute
        call_user_func_array([$this, 'beforeExecute'], array_values($action_params));

        // call the action
        $action = $this->classMethodForAction($action_name, $action_params);
        $this->action_result = $this->$action($action_params);

        if (!$this->action_result) {
            throw new lcActionException('Console task did not finish successfully');
        }

        // run after execute
        call_user_func_array([$this, 'afterExecute'], array_values($action_params));

        return $this->action_result;
    }

    protected function actionExists($action_name, ?array $action_params = null)
    {
        /*
         * We need to make this call with both is_callable, method_exists
        *  as the inherited classes may contain a __call()
        *  magic method which will be raised also lcObj as the last parent
        *  in this tree - throws an exception!
        */
        $method_name = $this->classMethodForAction($action_name, $action_params);

        if (!$method_name) {
            return false;
        }

        return is_callable([$this, $method_name]) && method_exists($this, $method_name);
    }

    protected function classMethodForAction($action_name, ?array $action_params = null)
    {
        return 'executeTask';
    }

    protected function confirm($message, $accept_string = 'y')
    {
        if (!function_exists('readline')) {
            return true;
        }

        /** @noinspection PhpComposerExtensionStubsInspection */
        $ret = readline($message . ' ');
        $input = strtolower(trim($ret));

        if ($input == strtolower($accept_string)) {
            return $input;
        }

        return false;
    }
}
