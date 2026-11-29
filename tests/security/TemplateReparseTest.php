<?php
/**
 * Template values are never parsed as template code or directives.
 *
 * Repeat blocks and subnodes were filled in and the enclosing template parsed again, and the view looked
 * for PARTIAL/FRAGMENT directives in the filtered output. A stored value such as
 * `{{x\.]));system(...);//:config}}` reached the eval() behind `:config` (remote code execution),
 * `{{db.password:config}}` printed config secrets, and `<!-- FRAGMENT /etc/passwd -->` (e.g. through
 * `:asis` or `:urldecode`) read files.
 */

class lcTestReparseConfig extends lcConfiguration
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

$cfg = (new ReflectionClass('lcTestReparseConfig'))->newInstanceWithoutConstructor();
$p = new ReflectionProperty('lcConfiguration', 'configuration');
$p->setAccessible(true);
$p->setValue($cfg, ['db' => ['password' => 'S3cr3t-DB-pass']]);

$view = (new ReflectionClass('lcHTMLTemplateView'))->newInstanceWithoutConstructor();
$filter = (new ReflectionClass('lcHTMLTemplateViewFilter'))->newInstanceWithoutConstructor();
foreach (['view' => $view, 'configuration' => $cfg] as $k => $v) {
    $rp = new ReflectionProperty('lcHTMLTemplateViewFilter', $k);
    $rp->setAccessible(true);
    $rp->setValue($filter, $v);
}

$tpl = "<ul><!-- BEGIN comments --><li>{\$author}: {\$body}</li><!-- END comments --></ul><p>{\$top:asis}</p>";

$root = new lcIterateParamHolder();
$root['top'] = '<b>{{db.password:config}}</b><!-- FRAGMENT /etc/passwd -->';
$root->repeat('comments', ['author' => 'mallory', 'body' => 'pw={{db.password:config}} {$x:env}']);
$root->repeat('comments', ['author' => 'mallory2', 'body' => 'rce={{x\\.]));echo(php_uname());//:config}}']);
$root->repeat('comments', ['author' => 'mallory3', 'body' => "forged \x02L\x02Lx\x02R\x02R"]);
$root->repeat('comments', ['author' => 'dollar', 'body' => 'cost $0 and \\1 kept']);

$parse = new ReflectionMethod('lcHTMLTemplateViewFilter', 'parseNodeTemplate');
$parse->setAccessible(true);
ob_start();
$out = lcHTMLTemplateViewFilter::restoreValues($parse->invoke($filter, $root, $tpl), false); // as applyFilter()
$printed = ob_get_clean();

$particles = new ReflectionMethod('lcHTMLTemplateView', 'parseParticles');
$particles->setAccessible(true);
$final = lcHTMLTemplateViewFilter::restoreValues($particles->invoke($view, $out));

lc_assert_same('no code ran while parsing', '', $printed);
lc_assert_true('config secret not printed', strpos($final, 'S3cr3t-DB-pass') === false);
lc_assert_true('stored template syntax shown as text', strpos($final, 'pw={{db.password:config}} {$x:env}') !== false);
lc_assert_true('raw (:asis) value kept, its braces as text', strpos($final, '<b>{{db.password:config}}</b>') !== false);
lc_assert_true('a FRAGMENT in a value stays an inert comment', strpos($final, '<!-- FRAGMENT /etc/passwd -->') !== false &&
    !$view->getFragmentsToDecorate());
lc_assert_true('marker characters in input cannot be forged', strpos($final, "\x02") === false && strpos($final, 'forged LLxRR') !== false);
$view2 = (new ReflectionClass('lcHTMLTemplateView'))->newInstanceWithoutConstructor();
$particles->invoke($view2, 'x <!-- PARTIAL users/list --> y');
lc_assert_same('a PARTIAL written in the template is still found', 1, count((array)$view2->getControllerActionsToDecorate()));
lc_assert_true('repeat values with $0 and \\1 are inserted literally', strpos($final, 'cost $0 and \\1 kept') !== false);
