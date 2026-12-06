<?php
/**
 * lcYamlFileParser: `env(NAME)` is resolved after parsing.
 *
 * Before: the raw text was substituted into the YAML, so a value with `: `, ` #` or quotes corrupted it,
 * and an unset variable stayed as the truthy string `env(NAME)` (a check reading it failed open).
 *
 * Needs ext-yaml (required by composer.json). Without it lcYamlFileParser falls back to spyc, which returns
 * 'true' as a string, so the typed-value checks fail (4 on a stock php:8.5-cli image) for that reason alone.
 */

if (!extension_loaded('yaml')) {
    echo "       note: ext-yaml is not loaded; the spyc fallback returns 'true' as a string, so the typed-value checks below fail\n";
}

$yml = <<<'YML'
app:
  dir: "{{app_dir}}/tmp"
  enabled: env(LC_T_ENABLED)
  disabled: env(LC_T_OFF)
  port: env(LC_T_PORT)
  secret: env(LC_T_SECRET)
  missing: env(LC_T_MISSING)
  empty: env(LC_T_EMPTY)
  url: "https://env(LC_T_HOST)/api"
  url_missing: "https://env(LC_T_MISSING)/api"
  hosts: env(LC_T_HOSTS)
  list: [env(LC_T_HOST), b]
YML;

$file = tempnam(sys_get_temp_dir(), 'lcyml') . '.yml';
file_put_contents($file, $yml);

$vars = [
    '{{app_dir}}' => '/srv/app',
    'env(LC_T_ENABLED)' => 'true',
    'env(LC_T_OFF)' => 'false',
    'env(LC_T_PORT)' => '6379',
    'env(LC_T_SECRET)' => "p: a'ss #word\"",
    'env(LC_T_EMPTY)' => '',
    'env(LC_T_HOST)' => 'example.com',
    'env(LC_T_HOSTS)' => '[a.example, b.example]',
];

$parser = new lcYamlFileParser($file);
$data = $parser->parse(['config_vars' => $vars]);
$app = $data['app'];
unlink($file);

lc_assert_same('{{var}} placeholders still replaced', '/srv/app/tmp', $app['dir']);
lc_assert_same('"true" is a boolean', true, $app['enabled']);
lc_assert_same('"false" is a boolean', false, $app['disabled']);
lc_assert_same('number is an int', 6379, $app['port']);
lc_assert_same('value with YAML syntax kept exactly', "p: a'ss #word\"", $app['secret']);
lc_assert_same('unset variable is null, not the literal', null, $app['missing']);
lc_assert_same('empty variable is null', null, $app['empty']);
lc_assert_same('inside a string: raw text', 'https://example.com/api', $app['url']);
lc_assert_same('inside a string, unset: empty', 'https:///api', $app['url_missing']);
lc_assert_same('flow list in a variable', ['a.example', 'b.example'], $app['hosts']);
lc_assert_same('variable as a list element', ['example.com', 'b'], $app['list']);
