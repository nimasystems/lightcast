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
    $p->setAccessible(true);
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
