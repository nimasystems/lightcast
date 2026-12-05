<?php

/*
 * Lightcast - A PHP MVC Framework
* Copyright (C) 2005 Nimasystems Ltd
*
* This program is NOT free software; you cannot redistribute and/or modify
* it's sources under any circumstances without the explicit knowledge and
* agreement of the rightful owner of the software - Nimasystems Ltd.
*
* This program is distributed WITHOUT ANY WARRANTY; without even the
* implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR
* PURPOSE.  See the LICENSE.txt file for more information.
*
* You should have received a copy of LICENSE.txt file along with this
* program; if not, write to:
* NIMASYSTEMS LTD
* Plovdiv, Bulgaria
* ZIP Code: 4000
* Address: 95 "Kapitan Raycho" Str.
* E-Mail: info@nimasystems.com
*/

/**
 * Cross-site request forgery checks for web requests that change data (security.csrf).
 *
 * security.csrf.check:
 *  - off (or unset): no check, as before;
 *  - origin: a POST, PUT, PATCH or DELETE the browser marks as coming from another site is refused (403). The
 *    browser's word: Sec-Fetch-Site "cross-site", or an Origin (else a Referer) whose host is neither the
 *    request host nor in request.allowed_hosts. Requests without these headers (servers: payment
 *    notifications, webhooks; very old browsers) and XMLHttpRequests (another site cannot add
 *    X-Requested-With without a CORS preflight) pass. No form needs changing;
 *  - token: as origin, and every other POST/PUT/PATCH/DELETE must also carry the session's token
 *    (getToken()) in the TOKEN_PARAM field or the X-CSRF-Token header.
 * security.csrf.exempt: modules ("webhooks") or module/action pairs ("payment/notify") never checked, for
 * pages another site posts to on purpose (payment provider returns). Names are compared case-insensitively
 * without "_" and "-".
 */
class lcCsrfGuard
{
    const MODE_OFF = 'off';
    const MODE_ORIGIN = 'origin';
    const MODE_TOKEN = 'token';

    /** Form field carrying the token (token mode). */
    const TOKEN_PARAM = '_csrf_token';

    /** Header carrying the token (token mode), as it appears in the server environment. */
    const TOKEN_HEADER_ENV = 'HTTP_X_CSRF_TOKEN';

    const SESSION_NAMESPACE = 'lc_csrf';
    const SESSION_KEY = 'token';
    const TOKEN_BYTES = 32;

    /**
     * @param mixed $mode security.csrf.check
     * @return string One of the MODE_ constants (unknown values: off).
     */
    public static function parseMode($mode)
    {
        $mode = is_string($mode) ? strtolower(trim($mode)) : $mode;

        if ($mode === true) {
            return self::MODE_ORIGIN;
        }

        return in_array($mode, [self::MODE_ORIGIN, self::MODE_TOKEN], true) ? $mode : self::MODE_OFF;
    }

    /**
     * @param string $method
     * @return bool Whether a request with this method is checked.
     */
    public static function isUnsafeMethod($method)
    {
        return in_array(strtoupper((string)$method), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    /**
     * Whether the browser says the request comes from another site.
     *
     * @param array $env Server variables (HTTP_SEC_FETCH_SITE, HTTP_ORIGIN, HTTP_REFERER, HTTP_HOST).
     * @param array $allowed_hosts request.allowed_hosts
     * @return bool
     */
    public static function isCrossSite(array $env, array $allowed_hosts = [])
    {
        $fetch_site = isset($env['HTTP_SEC_FETCH_SITE']) ? strtolower(trim((string)$env['HTTP_SEC_FETCH_SITE'])) : '';

        if ($fetch_site === 'cross-site') {
            return true;
        }

        $host = isset($env['HTTP_HOST']) ? (string)$env['HTTP_HOST'] : '';
        $origin = isset($env['HTTP_ORIGIN']) ? trim((string)$env['HTTP_ORIGIN']) : '';

        if ($origin !== '') {
            return !self::isOwnUrl($origin, $host, $allowed_hosts);
        }

        if ($fetch_site !== '') {
            // same-origin, same-site, none (typed in the address bar)
            return false;
        }

        $referer = isset($env['HTTP_REFERER']) ? trim((string)$env['HTTP_REFERER']) : '';

        return $referer !== '' && !self::isOwnUrl($referer, $host, $allowed_hosts);
    }

    /**
     * @param string $url An Origin or Referer value ("null" never matches).
     * @param string $host The request host.
     * @param array $allowed_hosts
     * @return bool Whether the URL's host is the request host or an allowed host.
     */
    public static function isOwnUrl($url, $host, array $allowed_hosts = [])
    {
        $parts = parse_url((string)$url);

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) ||
            !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        $url_host = strtolower($parts['host']);
        $host = strtolower(preg_replace('/:\d+$/', '', trim((string)$host)));

        if ($host !== '' && $url_host === $host) {
            return true;
        }

        // "*" in request.allowed_hosts accepts any Host; it must not make every site's Origin our own
        $allowed_hosts = array_values(array_filter($allowed_hosts, function ($entry) {
            return trim((string)$entry) !== '*';
        }));

        return $allowed_hosts && lcWebRequest::isAllowedHost($url_host, $allowed_hosts);
    }

    /**
     * @param string|null $module
     * @param string|null $action
     * @param array $exempt security.csrf.exempt
     * @return bool
     */
    public static function isExempt($module, $action, array $exempt)
    {
        $module = self::normaliseName($module);
        $action = self::normaliseName($action);

        foreach ($exempt as $entry) {
            $entry = explode('/', (string)$entry, 2);
            $e_module = self::normaliseName($entry[0]);
            $e_action = isset($entry[1]) ? self::normaliseName($entry[1]) : null;

            if ($e_module !== '' && $e_module === $module && ($e_action === null || $e_action === $action)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string|null $name
     * @return string
     */
    protected static function normaliseName($name)
    {
        return strtolower(str_replace(['_', '-'], '', trim((string)$name)));
    }

    /**
     * The session's token, created on first use (64 hex characters, safe in HTML attributes).
     *
     * @param lcStorage|null $storage
     * @return string Empty without a session.
     */
    public static function getToken($storage)
    {
        if (!$storage) {
            return '';
        }

        $token = $storage->get(self::SESSION_KEY, self::SESSION_NAMESPACE);

        if (is_string($token) && strlen($token) === self::TOKEN_BYTES * 2 && ctype_xdigit($token)) {
            return $token;
        }

        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        $storage->set(self::SESSION_KEY, $token, self::SESSION_NAMESPACE);

        return $token;
    }

    /**
     * @param lcStorage|null $storage
     * @param mixed $submitted
     * @return bool True only when the session has a token and the submitted one is identical (never creates one).
     */
    public static function isValidToken($storage, $submitted)
    {
        if (!$storage || !is_string($submitted) || $submitted === '') {
            return false;
        }

        $expected = $storage->get(self::SESSION_KEY, self::SESSION_NAMESPACE);

        return is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
    }

    /**
     * Whether a request may be dispatched.
     *
     * @param string $mode One of the MODE_ constants.
     * @param array $env Server variables.
     * @param string|null $module The routed module.
     * @param string|null $action The routed action.
     * @param array $exempt security.csrf.exempt
     * @param array $allowed_hosts request.allowed_hosts
     * @param lcStorage|null $storage The session (token mode).
     * @param mixed $submitted_token The TOKEN_PARAM field (token mode); the header is read from $env.
     * @return bool
     */
    public static function isAllowed($mode, array $env, $module, $action, array $exempt = [], array $allowed_hosts = [],
                                     $storage = null, $submitted_token = null)
    {
        if ($mode === self::MODE_OFF || !self::isUnsafeMethod(isset($env['REQUEST_METHOD']) ? $env['REQUEST_METHOD'] : '')) {
            return true;
        }

        if ($exempt && self::isExempt($module, $action, $exempt)) {
            return true;
        }

        if (isset($env['HTTP_X_REQUESTED_WITH']) && $env['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
            return true;
        }

        if (self::isCrossSite($env, $allowed_hosts)) {
            return false;
        }

        if ($mode !== self::MODE_TOKEN) {
            return true;
        }

        if (($submitted_token === null || $submitted_token === '') && isset($env[self::TOKEN_HEADER_ENV])) {
            $submitted_token = (string)$env[self::TOKEN_HEADER_ENV];
        }

        return self::isValidToken($storage, $submitted_token);
    }
}
