<?php
/**
 * Cache values are not trusted blindly: lcRedis signs values with HMAC when cache.signing_key is set (a forged or
 * unsigned entry reads as a miss); lcFileCache refuses keys with control characters (a tab or newline wrote extra
 * cache.meta lines); lcStrings::isSerialized() never builds objects.
 */

class lcTestCacheWakeup
{
    public static $woken = 0;

    public function __wakeup()
    {
        self::$woken++;
    }
}

$ser = serialize(['a' => 1]);
$signed = lcRedis::sign($ser, 'k1');
lc_assert_same('signed value carries the prefix', 0, strpos($signed, lcRedis::SIGNED_PREFIX));
lc_assert_same('verified with the key', $ser, lcRedis::verify($signed, 'k1'));
lc_assert_same('another key: miss', null, lcRedis::verify($signed, 'k2'));
lc_assert_same('unsigned value with a key set: miss', null, lcRedis::verify($ser, 'k1'));
lc_assert_same('tampered value: miss', null, lcRedis::verify(substr($signed, 0, -2) . '2;}', 'k1'));
lc_assert_same('no key: unsigned stored as is', $ser, lcRedis::sign($ser, ''));
lc_assert_same('no key: unsigned value read as before', $ser, lcRedis::verify($ser, ''));
lc_assert_same('no key: a signed value is still readable', $ser, lcRedis::verify($signed, ''));

// lcRedis::get() with a signing key does not unserialize a forged object
class lcTestRedisBackend
{
    public $data = [];

    public function get($k)
    {
        return isset($this->data[$k]) ? $this->data[$k] : null;
    }

    public function set($k, $v)
    {
        $this->data[$k] = $v;
        return true;
    }
}

$redis = new lcRedis();
$backend = new lcTestRedisBackend();
$bp = new ReflectionProperty('lcRedis', 'backend');
if (PHP_VERSION_ID < 80100) {
    $bp->setAccessible(true);
}
$bp->setValue($redis, $backend);
$redis->setOptions(['signing_key' => 'secret']);
$redis->set('ok', ['x' => 2]);
lc_assert_same('round trip with a key', ['x' => 2], $redis->get('ok'));
$backend->data['forged'] = serialize(new lcTestCacheWakeup());
lc_assert_same('forged entry: miss', null, $redis->get('forged'));
lc_assert_same('forged entry: no object built', 0, lcTestCacheWakeup::$woken);

// lcStrings::isSerialized()
lc_assert_same('isSerialized: array', true, lcStrings::isSerialized($ser));
lc_assert_same('isSerialized: object detected', true, lcStrings::isSerialized(serialize(new lcTestCacheWakeup())));
lc_assert_same('isSerialized: no __wakeup run', 0, lcTestCacheWakeup::$woken);
lc_assert_same('isSerialized: plain text', false, lcStrings::isSerialized('hello'));

// lcFileCache refuses a key with a control character
$fc = (new ReflectionClass('lcFileCache'))->newInstanceWithoutConstructor();

try {
    $fc->set("k\tforged\t1\t../../x", 'v');
    $refused = false;
} catch (lcInvalidArgumentException $e) {
    $refused = true;
}

lc_assert_same('lcFileCache: a key with a tab is refused', true, $refused);
