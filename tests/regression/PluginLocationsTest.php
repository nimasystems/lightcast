<?php
/**
 * lcProjectConfiguration::getPluginLocations(): a location may give its own web_path (shared plugins
 * installed under vendor/ are not served from /addons/plugins/). Plain paths keep /addons/plugins/.
 */

$cfg = (new ReflectionClass('lcProjectConfiguration'))->newInstanceWithoutConstructor();

$set = function ($name, $value) use ($cfg) {
    $r = new ReflectionClass($cfg);

    while ($r && !$r->hasProperty($name)) {
        $r = $r->getParentClass();
    }

    $p = $r->getProperty($name);
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue($cfg, $value);
};

$set('app_root_dir', '/srv/app');
$set('configuration', ['plugins' => ['locations' => [
    ['path' => 'vendor/nimasystems/lightcast-plugins/plugins', 'web_path' => '/addons/shared'],
    'addons/plugins',
]]]);

$locations = $cfg->getPluginLocations();

lc_assert_same('array entry: path made absolute', '/srv/app' . DS . 'vendor/nimasystems/lightcast-plugins/plugins', $locations[0]['path']);
lc_assert_same('array entry: its web_path, with a trailing slash', '/addons/shared/', $locations[0]['web_path']);
lc_assert_same('plain entry: default web path', '/addons/plugins/', $locations[1]['web_path']);
lc_assert_same('order kept (the later location wins on a name clash)', '/srv/app' . DS . 'addons/plugins', $locations[1]['path']);

// getAdditionalPluginLocations(): a project configuration class adds locations before the default ones
class lcTestProjectConfigurationWithShared extends lcProjectConfiguration
{
    protected function getAdditionalPluginLocations()
    {
        return [['path' => 'vendor/acme/shared-plugins/plugins', 'web_path' => '/addons/shared/']];
    }
}

$cfg2 = (new ReflectionClass('lcTestProjectConfigurationWithShared'))->newInstanceWithoutConstructor();
$root = new ReflectionProperty('lcProjectConfiguration', 'app_root_dir');
if (PHP_VERSION_ID < 80100) {
    $root->setAccessible(true);
}
$root->setValue($cfg2, '/srv/app');
$locations2 = $cfg2->getPluginLocations();

lc_assert_same('additional location first', '/srv/app' . DS . 'vendor/acme/shared-plugins/plugins', $locations2[0]['path']);
lc_assert_same('additional location web path', '/addons/shared/', $locations2[0]['web_path']);
lc_assert_same('then the default (project plugins win on a name clash)', '/srv/app' . DS . 'addons/plugins', $locations2[1]['path']);
