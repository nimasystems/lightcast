<?php
/**
 * lcConfiguration get/has/set/remove walk the array; the key is never run as code (it was eval()'d).
 */

class lcTestKeysConfig extends lcConfiguration
{
    public function getConfigParserVars(): array
    {
        return [];
    }

    public function getProjectConfigDir()
    {
    }

    public function getConfigDir()
    {
    }
}

$c = (new ReflectionClass('lcTestKeysConfig'))->newInstanceWithoutConstructor();
$p = new ReflectionProperty('lcConfiguration', 'configuration');
if (PHP_VERSION_ID < 80100) {
    $p->setAccessible(true);
}
$p->setValue($c, ['db' => ['password' => 'pw', 'port' => 0], 'flag' => false]);

lc_assert_same('nested get', 'pw', $c->get('db.password'));
lc_assert_same('missing key: null', null, $c->get('db.nope.deeper'));
lc_assert_same('zero value kept', 0, $c['db.port']);
lc_assert_same('false value kept', false, $c['flag']);
lc_assert_same('has()', true, $c->has('db.password'));
lc_assert_same('has() missing', false, $c->has('db.user'));

ob_start();
$r = $c->get("x']));echo('PWNED');//");
$printed = ob_get_clean();
lc_assert_same('a key with code in it runs nothing', '', $printed);
lc_assert_same('... and returns null', null, $r);

$c->set('a.b.c', 5);
lc_assert_same('set creates the path', 5, $c->get('a.b.c'));
$c['db.user'] = 'u';
lc_assert_same('offsetSet nested', 'u', $c->get('db.user'));
$c->remove('db.user');
lc_assert_same('remove', null, $c->get('db.user'));
lc_assert_same('remove keeps siblings', 'pw', $c->get('db.password'));
$c->remove('nope.x');
lc_assert_same('remove of a missing path is harmless', 'pw', $c->get('db.password'));
