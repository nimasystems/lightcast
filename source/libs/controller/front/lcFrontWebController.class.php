<?php
declare(strict_types=1);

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

/**
 *
 */
class lcFrontWebController extends lcFrontController
{
    /** @var lcWebRequest */
    protected $request;

    /**
     * @param $controller_name
     * @param $action_name
     * @param $action_type
     * @param $context_type
     * @param $context_name
     * @return lcController|lcWebController|null
     * @throws lcInvalidArgumentException
     * @throws lcNotAvailableException
     * @throws lcRequirementException
     * @throws lcSystemException
     */
    public function getControllerInstance($controller_name, $action_name = null, $action_type = null, $context_type = null, $context_name = null)
    {
        if (!$this->system_component_factory) {
            throw new lcNotAvailableException('System Component Factory not available');
        }

        $controller_instance = $this->system_component_factory->getControllerModuleInstance($controller_name, $context_type, $context_name);

        if (!$controller_instance) {
            return null;
        }

        // assign system objects
        $this->prepareControllerInstance($controller_instance);

        if ($this->default_decorator) {
            $controller_instance->setDefaultDecorator($this->default_decorator);
        }

        // assign request-based web path
        $web_path = $this->request->getUrlPrefix() . '/' . $controller_instance->getControllerName();
        $controller_instance->setWebPath($web_path);

        // resolve dependancies
        try {
            $controller_instance->loadDependencies();
        } catch (Exception $e) {
            throw new lcRequirementException('Web controller dependancies could not be loaded (' . $controller_instance->getControllerName() . '): ' .
                $e->getMessage(),
                $e->getCode(),
                $e);
        }

        // do not initialize the object yet! leave it to the caller
        return $controller_instance;
    }

    /**
     * @return void
     */
    protected function beforeDispatch()
    {
        // custom code before dispatching
    }

    /**
     * @param $controller_name
     * @param $action_name
     * @param array|null $params
     * @return bool
     */
    protected function shouldDispatch($controller_name, $action_name, array $params = null): bool
    {
        // security.csrf: a request from another site that would change data is refused
        if (!$this->isCsrfAllowed($controller_name, $action_name, $params)) {
            throw new lcAccessDeniedException('Cross-site request refused');
        }

        // handler called just before dispatching by front controller
        return $this->isRequestSuported();
    }

    /**
     * The security.csrf check (lcCsrfGuard) for the routed module and action.
     *
     * @param string $controller_name
     * @param string $action_name
     * @param array|null $params
     * @return bool
     */
    protected function isCsrfAllowed($controller_name, $action_name, array $params = null)
    {
        $mode = lcCsrfGuard::parseMode($this->configuration['security.csrf.check']);
        $request = $this->request;

        if ($mode === lcCsrfGuard::MODE_OFF || !$request instanceof lcWebRequest) {
            return true;
        }

        $env = [];

        foreach (['REQUEST_METHOD', 'HTTP_SEC_FETCH_SITE', 'HTTP_ORIGIN', 'HTTP_REFERER', 'HTTP_HOST',
                     'HTTP_X_REQUESTED_WITH', lcCsrfGuard::TOKEN_HEADER_ENV] as $k) {
            $v = $request->env($k);

            if ($v !== null && $v !== false) {
                $env[$k] = (string)$v;
            }
        }

        $token = isset($params[lcCsrfGuard::TOKEN_PARAM]) && is_string($params[lcCsrfGuard::TOKEN_PARAM]) ?
            $params[lcCsrfGuard::TOKEN_PARAM] : null;

        $allowed = lcCsrfGuard::isAllowed($mode, $env, $controller_name, $action_name,
            array_values(array_filter((array)$this->configuration['security.csrf.exempt'])),
            array_values(array_filter((array)$this->configuration['request.allowed_hosts'])),
            $this->getStorage(), $token);

        if (!$allowed) {
            $this->warning('Cross-site ' . $env['REQUEST_METHOD'] . ' refused: ' . $controller_name . '/' . $action_name .
                ' (Sec-Fetch-Site: ' . (isset($env['HTTP_SEC_FETCH_SITE']) ? $env['HTTP_SEC_FETCH_SITE'] : '-') .
                ', Origin: ' . (isset($env['HTTP_ORIGIN']) ? substr($env['HTTP_ORIGIN'], 0, 100) : '-') . ')');
        }

        return $allowed;
    }

    /**
     * @return bool
     */
    protected function isRequestSuported(): bool
    {
        $request = $this->request;

        // we do not handle
        return in_array($request->getMethod(), $this->getSupportedRequestMethods());
    }

    /**
     * @return array
     */
    protected function getSupportedRequestMethods(): array
    {
        return [
            lcHttpMethod::METHOD_GET,
            lcHttpMethod::METHOD_PUT,
            lcHttpMethod::METHOD_POST,
            lcHttpMethod::METHOD_DELETE,
        ];
    }

    /**
     * @param lcRequest $request
     * @return array
     */
    protected function prepareDispatchParams(lcRequest $request): array
    {
        // parse the request params and merge them
        // pass to forwarded method for easier access
        $params = [];

        /** @var lcWebRequest $request */

        // parse request params
        /** @var lcNameValuePair[] $request_params */
        $request_params = $request->getParams()->getArrayCopy();

        if ($request_params) {
            foreach ($request_params as $obj) {
                $params[$obj->getName()] = $obj->getValue();
            }
        }

        if ($request->isPost()) {
            // parse post params
            /** @var lcNameValuePair[] $post */
            $post = $request->getPostParams()->getArrayCopy();

            if ($post) {
                foreach ($post as $obj) {
                    if (isset($params[$obj->getName()])) {
                        continue;
                    }

                    $params[$obj->getName()] = $obj->getValue();
                }
            }
        } else if ($request->isPut()) {
            // parse put params
            /** @var lcNameValuePair[] $put */
            $put = $request->getPutParams()->getArrayCopy();

            if ($put) {
                foreach ($put as $obj) {
                    if (isset($params[$obj->getName()])) {
                        continue;
                    }

                    $params[$obj->getName()] = $obj->getValue();
                }
            }
        } else if ($request->isDelete()) {
            // parse delete params
            /** @var lcNameValuePair[] $delete */
            $delete = $request->getDeleteParams()->getArrayCopy();

            if ($delete) {
                foreach ($delete as $obj) {
                    if (isset($params[$obj->getName()])) {
                        continue;
                    }

                    $params[$obj->getName()] = $obj->getValue();
                }
            }
        }

        // parse get params
        /** @var lcNameValuePair[] $get */
        $get = $request->getGetParams()->getArrayCopy();

        if ($get) {
            foreach ($get as $obj) {
                if (isset($params[$obj->getName()])) {
                    continue;
                }

                $params[$obj->getName()] = $obj->getValue();
            }
        }

        // filter the input from request
        if ($params) {
            $this->filterForwardParams($params);
        }

        return $params;
    }

    /**
     * @param $controller_name
     * @param $action_name
     * @param array|null $action_params
     * @param array|null $options
     * @return void
     * @throws lcActionNotFoundException
     * @throws lcControllerForwardException
     * @throws lcControllerNotFoundException
     * @throws lcInvalidArgumentException
     * @throws lcLogicException
     * @throws lcNotAvailableException
     * @throws lcRenderException
     */
    protected function handleControllerNotReachable($controller_name, $action_name = null, array $action_params = null, array $options = null)
    {
        parent::handleControllerNotReachable($controller_name, $action_params, $options);

        /** @var lcWebResponse $response */
        $response = $this->response;

        if ($this->configuration['routing.send_http_errors']) {
            $this->info('Sending a HTTP 404 because no suitable module/action were found for the request');

            $response->sendHttpNotFound();
        }

        // final stop
        throw new lcControllerForwardException('Could not forward to controller action');
    }

    /**
     * @return void
     */
    protected function handleControllerNotReachableAfter()
    {
        // don't throw here - but in handleControllerNotReachable
    }
}
