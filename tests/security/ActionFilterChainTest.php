<?php
/**
 * The action filter chain: a denial is final, an allow does not skip later filters, and a filter with no
 * opinion (null) keeps the result of the filters before it. Before, a later filter returning null turned
 * a denial into an allow, and an allow stopped later filters from running.
 */

class lcTestChainFilter extends lcActionFilter
{
    public $result;
    public $calls = 0;

    public function __construct($result = null)
    {
        $this->result = $result;
    }

    public function getFilterCategory()
    {
        return null;
    }

    protected function getShouldApplyFilter()
    {
        return true;
    }

    protected function applyFilter(lcController $parent_controller, string $controller_name, string $action_name,
                                   ?array $request_params = null, ?array $controller_context = null)
    {
        $this->calls++;
        return $this->result;
    }
}

$controller = (new ReflectionClass('lcWebController'))->isAbstract() ?
    (new ReflectionClass(get_class(new class extends lcWebController {})))->newInstanceWithoutConstructor() :
    (new ReflectionClass('lcWebController'))->newInstanceWithoutConstructor();

$chain = function (array $results) {
    $filters = [];
    foreach ($results as $r) {
        $filters[] = new lcTestChainFilter($r);
    }
    for ($i = 0; $i < count($filters) - 1; $i++) {
        $filters[$i]->setNext($filters[$i + 1]);
    }
    return $filters;
};
$allowed = function ($out) {
    $r = $out ? $out['result'] : null;
    return !$r || !isset($r['allow_forward']) || (bool)$r['allow_forward'];
};

$f = $chain([['allow_forward' => false], null]);
$out = $f[0]->filterAction($controller, 'm', 'a');
lc_assert_same('deny then no opinion: denied', false, $allowed($out));
lc_assert_same('... and the second filter is not run', 0, $f[1]->calls);

$f = $chain([['allow_forward' => true], ['allow_forward' => false]]);
$out = $f[0]->filterAction($controller, 'm', 'a');
lc_assert_same('allow then deny: denied (the allow does not skip it)', false, $allowed($out));

$f = $chain([null, ['allow_forward' => false]]);
lc_assert_same('no opinion then deny: denied', false, $allowed($f[0]->filterAction($controller, 'm', 'a')));

$f = $chain([['allow_forward' => true], null]);
$out = $f[0]->filterAction($controller, 'm', 'a');
lc_assert_same('allow then no opinion: allowed', true, $allowed($out));
lc_assert_true('... with the allowing filter\'s result', $out['filter'] === $f[0]);

$f = $chain([null, null]);
lc_assert_same('no opinions: allowed', true, $allowed($f[0]->filterAction($controller, 'm', 'a')));

$f = $chain([['allow_forward' => false]]);
lc_assert_same('single deny: denied', false, $allowed($f[0]->filterAction($controller, 'm', 'a')));
