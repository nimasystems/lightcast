<?php
/**
 * lcSpatialUtils::generateRandomPoint() doesn't use lcg_value() (deprecated since PHP 8.4) and still returns
 * a point within the radius.
 */

$errors = [];
set_error_handler(function ($no, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . basename($file) . ':' . $line;
    return true;
});

$within = true;
for ($i = 0; $i < 50; $i++) {
    list($lat, $lng) = lcSpatialUtils::generateRandomPoint([42.7, 23.3], 10);
    // 10 miles is about 0.145 degrees of latitude; longitude degrees are shorter at 42.7N
    $within = $within && abs($lat - 42.7) <= 0.15 && abs($lng - 23.3) <= 0.2;
}
lc_assert_true('random points are within the radius', $within);

restore_error_handler();
lc_assert_same('no deprecation or warning', [], array_values(array_unique($errors)));
