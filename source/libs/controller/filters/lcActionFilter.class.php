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
abstract class lcActionFilter extends lcSysObj
{
    /** @var ?lcActionFilter|null */
    protected ?lcActionFilter $next = null;

    public function shutdown()
    {
        if ($this->next) {
            $this->next->shutdown();
            $this->next = null;
        }

        parent::shutdown();
    }

    public function setNext(lcActionFilter $filter)
    {
        assert($filter !== $this);
        $this->next = $filter;
    }

    public function filterAction(lcController $parent_controller, string $controller_name, string $action_name,
                                 ?array        $request_params = null, ?array $controller_context = null,
                                 ?array        $skip_filter_categories = null): array
    {
        $filter_category = $this->getFilterCategory();
        $filter_result = null;

        if ($this->getShouldApplyFilter() &&
            (!$filter_category ||
                (null !== $skip_filter_categories && !in_array($filter_category, $skip_filter_categories)) ||
                null === $skip_filter_categories)
        ) {
            try {
                // if a filter returns true it means it takes responsibility
                // over the action and we stop further processing
                $filter_result = $this->applyFilter($parent_controller, $controller_name, $action_name, $request_params, $controller_context);
            } catch (Exception $e) {
                throw new lcFilterException('Could not apply action filter (' . get_class($this) . '): ' .
                    $e->getMessage(),
                    $e->getCode(),
                    $e
                );
            }
        }

        $own = [
            'filter' => &$this,
            'result' => $filter_result,
        ];

        // a denial ends the chain: no later filter may turn it into an allow
        $denied = is_array($filter_result) && isset($filter_result['allow_forward']) && !$filter_result['allow_forward'];

        if ($denied || !$this->next) {
            return $own;
        }

        // an allow does not skip later filters (they may still deny)
        $next = $this->next->filterAction($parent_controller, $controller_name, $action_name,
            $request_params, $controller_context, $skip_filter_categories);

        // later filters with no opinion keep this filter's result
        if (!$next || !isset($next['result'])) {
            return $own;
        }

        return $next;
    }

    abstract public function getFilterCategory();

    abstract protected function getShouldApplyFilter();

    /**
     * @param lcController $parent_controller
     * @param string $controller_name
     * @param string $action_name
     * @param array|null $request_params
     * @param array|null $controller_context
     * @return mixed
     */
    abstract protected function applyFilter(lcController $parent_controller, string $controller_name,
                                            string       $action_name, ?array $request_params = null,
                                            ?array        $controller_context = null);
}
