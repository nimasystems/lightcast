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

class lcConsoleRequest extends lcRequest implements iDebuggable
{
    const SILENT_PARAM_NAME = 'silent';

    /**
     * @var array
     */
    protected $argv;

    /**
     * @var array
     */
    protected $argc;

    /*
     * Initialization of the Request
    */
    public function initialize()
    {
        parent::initialize();
    }

    public function getListenerEvents()
    {
        return [
            'router.detect_parameters' => 'onRouterDetectParameters',
        ];
    }

    public function getDebugInfo(): array
    {
        return [
            'argv' => $this->argv,
            'argc' => $this->argc,
            'params' => $this->params,
        ];
    }

    public function getShortDebugInfo(): array
    {
        return [];
    }

    public function onRouterDetectParameters(lcEvent $event)
    {
        $request_params = $event->getParams();

        $processed_event = $this->event_dispatcher->filter(
            new lcEvent('request.filter_parameters', $this,
                ['context' => $this->getRequestContext(), 'parameters' => $request_params]
            ), []);

        if ($processed_event->isProcessed()) {
            $request_params = (array)$processed_event->getReturnValue();
        }

        assert($request_params && is_array($request_params) && isset($request_params['params']));

        $pparams = isset($request_params['params']) ? $request_params['params'] : null;

        $this->params = new lcArrayCollection($pparams);

        $this->event_dispatcher->notify(new lcEvent('request.load_parameters', $this, $pparams));

        // process the silent output parameter
        $this->is_silent = isset($pparams[self::SILENT_PARAM_NAME]) ? (bool)$pparams[self::SILENT_PARAM_NAME] : false;
    }

    public function getRequestContext()
    {
        return [
            'argc' => $this->argc,
            'argv' => $this->argv,
        ];
    }

    /**
     * A console request has no transport. Code shared with web requests (e.g. building absolute URLs in
     * a task) can still ask; request.console_secure: true makes it answer HTTPS.
     *
     * @return bool
     */
    public function isSecure()
    {
        return $this->configuration ? (bool)$this->configuration['request.console_secure'] : false;
    }

    public function getArgv()
    {
        return $this->argv;
    }

    public function getArgc()
    {
        return $this->argc;
    }

    protected function beforeAttachRegisteredEvents()
    {
        parent::beforeAttachRegisteredEvents();

        $this->argv = $this->env('argv');
        $this->argc = $this->env('argc');
        $this->params = new lcArrayCollection($this->argv);
    }
}
