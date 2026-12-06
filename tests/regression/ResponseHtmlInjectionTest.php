<?php
/**
 * lcWebResponse::processHtmlContent() inserts custom head/body code with preg_replace(). The code was
 * used as the replacement string, so `$1`, `\1` and `\\` in it were read as back-references, and the
 * body-start injection replaced `<body ...>` with a bare `<body>`, dropping its attributes.
 *
 * processHtmlContent() needs a full response context, so these checks run the same patterns it uses
 * with lcWebResponse::pregLiteral() (private).
 */

$literal = new ReflectionMethod('lcWebResponse', 'pregLiteral');
if (PHP_VERSION_ID < 80100) {
    $literal->setAccessible(true);
}

$js = "var s = 'a1b'.replace(/(\\d)/, '\$1\$1'); var p = 'C:\\\\tmp'; \$('#x').hide();";
$html = '<html><head></head><body class="home" data-page="1"><p>x</p></body></html>';

$out = preg_replace('/<\/body>/i', $literal->invoke(null, $js) . "\n" . '</body>', $html);
lc_assert_true('body end: JS with $1, \\\\ and $( survives unchanged', strpos($out, $js . "\n</body>") !== false);

$out = preg_replace('/<body(.*?)>/i', '<body$1>' . "\n" . $literal->invoke(null, '<div>$0 \\1</div>'), $html);
lc_assert_true('body start: attributes kept', strpos($out, '<body class="home" data-page="1">') !== false);
lc_assert_true('body start: $0 and \\1 inserted literally', strpos($out, '<div>$0 \\1</div>') !== false);

$out = preg_replace('/<head>/i', '<head>' . $literal->invoke(null, '<meta content="$5 \\0">'), $html);
lc_assert_true('head start: literal', strpos($out, '<head><meta content="$5 \\0">') !== false);

lc_assert_same('null becomes an empty string', '', $literal->invoke(null, null));
