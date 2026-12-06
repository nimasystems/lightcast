<?php
/**
 * The router sees the path the way nginx does: decoded once, dot segments resolved, repeated slashes merged
 * (lcWebRequest::normalizePath()), and lcPatternRouting strips a full URL only at the start. Before, the router
 * matched "/admin/users/../../index.php" as /admin/users while nginx served /index.php, and decoded an already
 * decoded PATH_INFO a second time.
 */

lc_assert_same('dot segments resolved', '/index.php', lcWebRequest::normalizePath('/admin/users/../../index.php'));
lc_assert_same('encoded dot segments resolved', '/index.php', lcWebRequest::normalizePath('/admin/users/%2e%2e/%2E%2E/index.php'));
lc_assert_same('above the root stays at the root', '/etc', lcWebRequest::normalizePath('/../../etc'));
lc_assert_same('repeated slashes merged', '/a/b', lcWebRequest::normalizePath('//a///b'));
lc_assert_same('single dots dropped', '/a/b', lcWebRequest::normalizePath('/a/./b'));
lc_assert_same('trailing slash kept', '/news/', lcWebRequest::normalizePath('/news/'));
lc_assert_same('trailing dot segment: a directory', '/a/', lcWebRequest::normalizePath('/a/b/..'));
lc_assert_same('decoded once', '/a%2e%2e/x y', lcWebRequest::normalizePath('/a%252e%252e/x%20y'));
lc_assert_same('already decoded (PATH_INFO from the server): not decoded again', '/a%2e%2e',
    lcWebRequest::normalizePath('/a%2e%2e', false));
lc_assert_same('NUL removed', '/ab', lcWebRequest::normalizePath("/a\0b", false));
lc_assert_same('empty stays empty', '', lcWebRequest::normalizePath(''));
lc_assert_same('root', '/', lcWebRequest::normalizePath('/'));
lc_assert_same('plain path unchanged', '/catalog/chairs/123-name', lcWebRequest::normalizePath('/catalog/chairs/123-name'));

// lcPatternRouting: a full URL is stripped only at the start
$normalize = new ReflectionMethod('lcPatternRouting', 'normalizeUrl');
if (PHP_VERSION_ID < 80100) {
    $normalize->setAccessible(true);
}
$routing = (new ReflectionClass('lcPatternRouting'))->newInstanceWithoutConstructor();
lc_assert_same('"http://" inside the path is kept', '/x/http://evil.test/admin/users',
    $normalize->invoke($routing, '/x/http://evil.test/admin/users'));
lc_assert_same('a full URL at the start is reduced to its path', '/admin/users',
    $normalize->invoke($routing, 'http://example.com/admin/users'));
