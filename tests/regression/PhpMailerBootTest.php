<?php
/**
 * The vendored PHPMailer loads the way boot/bootstrap.php loads it (the exact require_once lines, in order,
 * no autoloader) and renders a message, without any error or deprecation. A newer PHPMailer needs more files
 * than an older one (OAuthTokenProvider), so a missing require only shows in a fresh process.
 */

$bootstrap = file_get_contents(ROOT . DS . 'source' . DS . 'libs' . DS . 'boot' . DS . 'bootstrap.php');
preg_match_all('#^require_once ROOT \. DS \. \'source\' \. DS \. \'3rdparty\' \. DS \. \'PHPMailer\'.*;$#m', $bootstrap, $m);

lc_assert_true('bootstrap.php has PHPMailer require lines', count($m[0]) >= 5);

$script = sys_get_temp_dir() . DS . 'lc_phpmailer_boot_' . getmypid() . '.php';
file_put_contents($script, "<?php\ndefine('ROOT', " . var_export(ROOT, true) . ");\ndefine('DS', DIRECTORY_SEPARATOR);\n"
    . implode("\n", $m[0]) . "\n"
    . '$p = new PHPMailer\PHPMailer\PHPMailer(true);' . "\n"
    . '$p->setFrom("a@example.com"); $p->addAddress("b@example.com"); $p->Subject = "S"; $p->Body = "B"; $p->preSend();' . "\n"
    . 'echo "OK:" . (strpos($p->getSentMIMEMessage(), "Subject: S") !== false ? "1" : "0");' . "\n");

$out = trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=1 '
    . escapeshellarg($script) . ' 2>&1'));
@unlink($script);

lc_assert_same('PHPMailer loads from the bootstrap requires and renders a message', 'OK:1', $out);
