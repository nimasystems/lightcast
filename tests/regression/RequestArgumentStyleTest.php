<?php
/**
 * lcController::checkShouldUseRequestArgument(): which actions receive the request object.
 *
 * Before (2.0): an `int` first parameter threw a ReflectionException (`new ReflectionClass("int")`), and
 * only a direct subclass of lcWebRequest was recognised, not a deeper one.
 */

class lcTestRequestSubclass extends lcWebRequest
{
}

class lcTestRequestSubSubclass extends lcTestRequestSubclass
{
}

class cTestRequestStyle extends lcWebController
{
    public function actionPlain($id = null)
    {
    }

    public function actionTyped(lcWebRequest $request)
    {
    }

    public function actionSubclass(lcTestRequestSubclass $request)
    {
    }

    public function actionSubSubclass(lcTestRequestSubSubclass $request)
    {
    }

    public function actionInt(int $id)
    {
    }

    public function actionNone()
    {
    }

    public static function check($controller, $action)
    {
        return self::checkShouldUseRequestArgument($controller, $action, 'lcWebRequest');
    }
}

$ctrl = (new ReflectionClass('cTestRequestStyle'))->newInstanceWithoutConstructor();

lc_assert_same('untyped first parameter: params style', false, cTestRequestStyle::check($ctrl, 'actionPlain'));
lc_assert_same('lcWebRequest first parameter: request style (same controller, after a params action)', true,
    cTestRequestStyle::check($ctrl, 'actionTyped'));
lc_assert_same('subclass of lcWebRequest: request style', true, cTestRequestStyle::check($ctrl, 'actionSubclass'));
lc_assert_same('subclass of a subclass: request style', true, cTestRequestStyle::check($ctrl, 'actionSubSubclass'));
lc_assert_same('int first parameter: params style, no ReflectionException', false, cTestRequestStyle::check($ctrl, 'actionInt'));
lc_assert_same('no parameters: params style', false, cTestRequestStyle::check($ctrl, 'actionNone'));
lc_assert_same('cached result is per action', false, cTestRequestStyle::check($ctrl, 'actionPlain'));
