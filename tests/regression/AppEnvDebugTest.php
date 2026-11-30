<?php
/**
 * DO_DEBUG needs an explicit APP_ENV: when APP_ENV is set nowhere, Dotenv falls back to 'dev', which
 * turned debug output on in production. lcApplicationConfiguration::isAppEnvSet() tells the two apart.
 */

$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lc-appenv-' . bin2hex(random_bytes(4));
mkdir($dir);
$env = $dir . DIRECTORY_SEPARATOR . '.env';

$saved = [$_SERVER['APP_ENV'] ?? null, $_ENV['APP_ENV'] ?? null, getenv('APP_ENV')];
unset($_SERVER['APP_ENV'], $_ENV['APP_ENV']);
putenv('APP_ENV');

file_put_contents($env, "DB_HOST=localhost\n# APP_ENV=prod\n");
lc_assert_same('not in the environment, commented out in .env: not set', false, lcApplicationConfiguration::isAppEnvSet($env));

file_put_contents($env . '.local', "export APP_ENV=prod\n");
lc_assert_same('in .env.local: set', true, lcApplicationConfiguration::isAppEnvSet($env));
unlink($env . '.local');

file_put_contents($env, "APP_ENV=dev\n");
lc_assert_same('in .env: set', true, lcApplicationConfiguration::isAppEnvSet($env));

file_put_contents($env, "X=1\n");
putenv('APP_ENV=prod');
lc_assert_same('in the real environment: set', true, lcApplicationConfiguration::isAppEnvSet($env));
putenv('APP_ENV');

lc_assert_same('no .env file at all: not set', false, lcApplicationConfiguration::isAppEnvSet($dir . DIRECTORY_SEPARATOR . 'missing'));

unlink($env);
rmdir($dir);

if ($saved[0] !== null) { $_SERVER['APP_ENV'] = $saved[0]; }
if ($saved[1] !== null) { $_ENV['APP_ENV'] = $saved[1]; }
if ($saved[2] !== false) { putenv('APP_ENV=' . $saved[2]); }
