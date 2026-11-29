<?php
/*
 * Lightcast - A PHP MVC Framework
 * Copyright (C) 2005 Nimasystems Ltd
 *
 * This program is free software: you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 */

/**
 * Builds lcFileLoggerNG's per-request dump with secrets removed.
 *
 * The dump is written in front of the first log entry a web request produces: the request line,
 * GET/POST/PUT/DELETE parameters, cookies, route parameters and all request headers. Unredacted, it
 * puts plaintext passwords from sign-in posts, session and remember-me cookies, Authorization headers
 * and one-time link tokens (in the URL and the Referer) into the log files.
 *
 * The dump is built from the request object, in the logger's layout:
 *  - parameter lines have every sensitive key's value (SENSITIVE_PARAM) masked at any nesting depth,
 *    including inside JSON or form-encoded values, and hex runs of 32+ characters masked;
 *  - the cookie line keeps cookie names only;
 *  - sensitive headers are masked; an OAuth 1.0 header keeps only an allow-list of non-secret fields,
 *    its token becomes a short SHA-256 reference, and a header it cannot fully parse is masked whole;
 *  - the request line, route line and Referer have hex runs of 32+ characters and sensitive query
 *    values masked;
 *  - CR and LF inside any value are escaped, so no value can start a line of its own.
 *
 * Building from the request object, rather than rewriting a finished string, means a value that
 * contains line breaks cannot smuggle text past the redaction.
 */
class lcLogRedactor
{
    /** What a removed value is replaced with. */
    const MASK = '[redacted]';

    /** Parameter, query and nested array keys whose values are never logged. */
    const SENSITIVE_WORDS =
        'pass|pwd|secret|token|signature|verifier|api[_-]?key|private[_-]?key|(?:access|secret|auth)[_-]?key|authori[sz]ation|auth(?!or)|credential|sid|sess(?:ion)?|remember|hash|card[_-]?(?:number|num|no|code)|cvv|cvc|csc|security[_-]?code|(?:reset|activation|verification|confirm(?:ation)?)[_-]?code|iban|otp';

    /** SENSITIVE_WORDS as a pattern matched against a key name. */
    const SENSITIVE_PARAM = '/(?:' . self::SENSITIVE_WORDS . ')/i';

    /**
     * A sensitive word inside a key, optional closing quote/escape, then ':' or '=' and a value that is
     * not the mask: the fail-closed check of redactEmbedded() (quoted, single-quoted, unquoted and
     * escaped keys alike).
     */
    const SENSITIVE_ASSIGNMENT = '/(?:' . self::SENSITIVE_WORDS . ')[\\w\\-\\[\\]%.]*+[\'"\\\\\\s]*+[:=](?!\\s*+\\\\?[\'"]?\\[redacted\\])\\s*+\\S/i';

    /** A quoted JSON-style key followed by ':' and a value that is not the mask (keys decoded before the check). */
    const QUOTED_KEY_ASSIGNMENT = '/"((?:[^"\\\\]|\\\\.)*+)"\\s*+:(?!\\s*+"\\[redacted\\]")/';

    /** Values longer than this are masked whole rather than scanned (the dump keeps 500 bytes anyway). */
    const MAX_EMBEDDED_LEN = 65536;

    /** How many times redactEmbedded() URL-decodes a value looking for hidden assignments. */
    const MAX_DECODE_ROUNDS = 4;

    /** Request headers whose values are never logged (besides the special-cased Authorization/Cookie). */
    const SENSITIVE_HEADER =
        '/^(?:authorization|proxy-authorization|cookie)$|token|secret|signature|api-?key|access-?key|auth(?!or)|password|session|credential/i';

    /** OAuth 1.0 header fields kept as they are. Every other field is masked. */
    const OAUTH_KEEP_FIELDS = ['realm', 'oauth_consumer_key', 'oauth_signature_method', 'oauth_timestamp',
        'oauth_nonce', 'oauth_version'];

    /** One `name=value` item of an OAuth header, value quoted or bare. */
    const OAUTH_ITEM = '\s*([A-Za-z0-9_-]+)\s*=\s*("[^"]*"|[^,"]*)\s*';

    /** The per-value cap in the dump (lcBaseCollection::MAX_LOGGED_VAR_VAL_LEN). */
    const MAX_VALUE_LEN = lcBaseCollection::MAX_LOGGED_VAR_VAL_LEN;

    /**
     * Builds the request dump with every secret masked.
     *
     * @param lcWebRequest $request The request.
     * @param string $app_name The application name for the intro line.
     * @param string $tick The time stamp for the REQUEST START line.
     * @return string The dump ("\r\n" lines, ending with a blank line).
     */
    public static function buildRequestDump(lcWebRequest $request, string $app_name, string $tick): string
    {
        $xff = (string)$request->getXForwardedFor();
        $referer = (string)$request->getHttpReferer();
        $agent = (string)$request->getHttpUserAgent();

        $buffer = ['', '******************** REQUEST START [' . $tick . ']', ''];

        $buffer[] = self::oneLine(self::redactUrlish(
            $request->getRealRemoteAddr() . ' ' .
            ($xff !== '' ? '*-> ' . $xff . '* ' : '') .
            '[' . date('r', (int)$request->getRequestTime()) . '] ' .
            '[' . $app_name . '] ' .
            ($request->isXmlHttpRequest() ? '[XML-HTTP] ' : '') .
            '"' . $request->getRequestMethod() . ' ' . $request->getRequestUri() . '" ' .
            '"' . ($referer !== '' ? $referer : '-') . '" ' .
            '"' . ($agent !== '' ? $agent : '-') . '"'
        ));

        foreach (['Get' => 'getGetParams', 'Post' => 'getPostParams', 'Put' => 'getPutParams',
                     'Del' => 'getDeleteParams'] as $label => $getter) {
            $str = self::formatCollection($request->$getter());

            if ($str !== '') {
                $buffer[] = $label . ': {' . $str . '}';
            }
        }

        $str = self::cookieNames($request->getCookies());

        if ($str !== '') {
            $buffer[] = 'Cookies: {' . $str . '}';
        }

        $str = self::oneLine((string)$request->getFiles());

        if ($str !== '') {
            // upload metadata (field, file name, size, tmp path); no secrets
            $buffer[] = 'Files: {' . $str . '}';
        }

        $str = self::formatCollection($request->getParams());

        if ($str !== '') {
            $buffer[] = 'Route: {' . self::redactUrlish($str) . '}';
        }

        $headers = $request->getApacheHeaders();

        if ($headers) {
            $buffer[] = '';

            foreach ($headers as $key => $val) {
                $buffer[] = self::redactHeaderLine(self::oneLine((string)$key) . ': ' . self::oneLine((string)$val));
            }
        }

        return implode("\r\n", $buffer) . "\r\n\r\n";
    }

    /**
     * Masks one "Name: value" header line when the header is sensitive.
     *
     * @param string $line A header line.
     * @return string The line, its value masked or reduced as needed.
     */
    public static function redactHeaderLine(string $line): string
    {
        $pos = strpos($line, ': ');

        if ($pos === false) {
            return $line;
        }

        $name = substr($line, 0, $pos);
        $value = substr($line, $pos + 2);
        $lname = strtolower($name);

        if ($lname === 'authorization' || $lname === 'proxy-authorization') {
            return $name . ': ' . self::redactAuthorization($value);
        }

        if ($lname === 'cookie') {
            // keep which cookies were sent, never their values
            $names = [];

            foreach (explode(';', $value) as $pair) {
                $n = trim((string)strtok($pair, '='));

                if ($n !== '') {
                    $names[] = $n . '=' . self::MASK;
                }
            }

            return $name . ': ' . implode('; ', $names);
        }

        if (preg_match(self::SENSITIVE_HEADER, $name)) {
            return $name . ': ' . self::MASK;
        }

        // any other header may carry a URL with a token (Referer, Origin, X-Original-URL, X-Forwarded-Uri...)
        return $name . ': ' . self::redactUrlish($value);
    }

    /**
     * Reduces an Authorization header value to what is safe to keep.
     *
     * OAuth 1.0: the header must parse completely as `name=value` items separated by commas (quoted or
     * bare values, any case, spaces around `=`); otherwise only the scheme is kept. Fields on the
     * allow-list stay, oauth_token becomes `ref:<8 hex>` (a SHA-256 prefix, the same for every request
     * with that token), every other field is masked. Any other scheme (Basic, Bearer, ...) keeps only its
     * name.
     *
     * @param string $value The header value.
     * @return string The redacted value.
     */
    public static function redactAuthorization(string $value): string
    {
        $value = trim($value);
        $scheme = (string)strtok($value, " \t");

        if ($scheme === $value) {
            return self::MASK;
        }

        if (strcasecmp($scheme, 'OAuth') !== 0) {
            return $scheme . ' ' . self::MASK;
        }

        $rest = substr($value, strlen($scheme));

        // fail closed: anything the item grammar does not account for masks the whole header
        if (!preg_match('/^(?:' . self::OAUTH_ITEM . ',)*' . self::OAUTH_ITEM . ',?\s*$/', $rest)) {
            return $scheme . ' ' . self::MASK;
        }

        preg_match_all('/' . self::OAUTH_ITEM . '(?:,|$)/', $rest, $items, PREG_SET_ORDER);
        $out = [];

        foreach ($items as $item) {
            $field = strtolower($item[1]);
            $raw = $item[2];
            $quoted = strlen($raw) >= 2 && $raw[0] === '"';
            $plain = $quoted ? substr($raw, 1, -1) : $raw;

            if (in_array($field, self::OAUTH_KEEP_FIELDS, true)) {
                $shown = $plain;
            } else if ($field === 'oauth_token' && $plain !== '') {
                $shown = 'ref:' . substr(hash('sha256', rawurldecode($plain)), 0, 8);
            } else {
                $shown = self::MASK;
            }

            $out[] = $item[1] . '="' . $shown . '"';
        }

        return $scheme . ' ' . implode(', ', $out);
    }

    /**
     * Masks link tokens and sensitive query values in text that contains URLs.
     *
     * One-time link tokens (activation, password reset, remember-me) are typically runs of 32 or more
     * hex characters; slugs and ids are not.
     *
     * @param string $text A request line, Referer or route line.
     * @return string The text with tokens masked.
     */
    public static function redactUrlish(string $text): string
    {
        $text = self::maskHexRuns($text);

        return (string)preg_replace_callback(
            '/([?&;])([^=&#\s"]+)=([^&#\s"]*)/',
            static function (array $m): string {
                return preg_match(self::SENSITIVE_PARAM, rawurldecode($m[2]))
                    ? $m[1] . $m[2] . '=' . self::MASK
                    : $m[0];
            },
            $text
        );
    }

    /**
     * Formats a parameter collection the way lcArrayCollection::__toString() does, with every sensitive
     * key's value masked and line breaks escaped.
     *
     * @param mixed $collection An lcArrayCollection of lcNameValuePair, an array, or null.
     * @return string "name=value, name=value"
     */
    public static function formatCollection($collection): string
    {
        $out = [];

        foreach (self::pairs($collection) as $name => $value) {
            if (preg_match(self::SENSITIVE_PARAM, (string)$name)) {
                $value = self::MASK;
            } else if (is_array($value)) {
                $value = self::redactArray($value);
            } else if (is_string($value)) {
                $value = self::redactEmbedded($value);
            }

            if (is_string($value) && strlen($value) > self::MAX_VALUE_LEN) {
                $value = substr($value, 0, self::MAX_VALUE_LEN);
            }

            // link tokens travel in form fields and query values too (hidden reset/activation fields)
            $out[] = self::maskHexRuns(self::oneLine($name . '=' . (is_string($value) ? $value : var_export($value, true))));
        }

        return implode(', ', $out);
    }

    /**
     * Masks sensitive keys at any depth of a nested parameter array (e.g. member[password]).
     *
     * @param array $value The parameter value.
     * @return array The same array with sensitive values masked.
     */
    public static function redactArray(array $value): array
    {
        foreach ($value as $k => $v) {
            if (is_string($k) && preg_match(self::SENSITIVE_PARAM, $k)) {
                $value[$k] = self::MASK;
            } else if (is_array($v)) {
                $value[$k] = self::redactArray($v);
            } else if (is_string($v)) {
                $value[$k] = self::redactEmbedded($v);
            }
        }

        return $value;
    }

    /**
     * Masks secrets inside a parameter value that is itself encoded data.
     *
     * Some forms post a field whose value is a whole serialized form (e.g. a validation helper's
     * `__postData=username=...&password=...`) or a JSON body. Key-based masking cannot see inside such a
     * string, so the value is read the way the consuming code would read it:
     *  - JSON (`{...}` or `[...]` that json_decode() accepts): decoded, every sensitive key's value
     *    masked whole at any depth, keys compared after decoding, then re-encoded;
     *  - JSON-looking text that does not decode but names a sensitive key: masked whole;
     *  - form-encoded text: every `key=value` pair whose URL-decoded key is sensitive has its value
     *    masked up to the next `&` (the only separator parse_str() uses), so quotes, spaces, `;` or `#`
     *    inside a value cannot end the mask early.
     * A final fail-closed pass masks the whole value if any normalised form of it (URL-decoded, unescaped)
     * still assigns a value to a sensitive key.
     *
     * @param string $value A parameter value.
     * @return string The value with every sensitive key's value masked.
     */
    public static function redactEmbedded(string $value): string
    {
        if (strlen($value) > self::MAX_EMBEDDED_LEN) {
            return self::MASK;
        }

        $trimmed = ltrim($value);

        if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            $decoded = json_decode($trimmed, true);

            if (is_array($decoded)) {
                $encoded = json_encode(self::redactArray($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                return $encoded !== false ? $encoded : self::MASK;
            }

            // not valid JSON, but shaped like it and naming a sensitive key: fail closed
            if (preg_match_all('/"([^"]*)"\\s*:/', $trimmed, $keys) &&
                preg_grep(self::SENSITIVE_PARAM, $keys[1])) {
                return self::MASK;
            }
        }

        if (strpos($value, '=') !== false) {
            $replaced = preg_replace_callback(
                '/(^|[?&;])([^=&;]++)=([^&]*+)/',
                static function (array $m): string {
                    // a PCRE error (false) counts as sensitive: fail closed
                    if (preg_match(self::SENSITIVE_PARAM, urldecode($m[2])) !== 0) {
                        return $m[1] . $m[2] . '=' . self::MASK;
                    }

                    // a form value that is itself JSON (e.g. data={"password":...}), URL-encoded or not
                    $inner = urldecode($m[3]);
                    $lead = ltrim($inner);

                    if ($lead !== '' && ($lead[0] === '{' || $lead[0] === '[')) {
                        return $m[1] . $m[2] . '=' . self::redactEmbedded($inner);
                    }

                    return $m[0];
                },
                $value
            );

            if ($replaced === null) {
                return self::MASK;
            }

            $value = $replaced;
        }

        // fail closed: a sensitive key still assigned an unmasked value in any normalised form of the
        // text (URL-decoded repeatedly, backslash-unescaped, quoted or unquoted keys) masks the whole value
        $forms = [$value];
        $current = $value;

        for ($i = 0; $i < self::MAX_DECODE_ROUNDS; $i++) {
            $next = rawurldecode(str_replace('+', ' ', $current));

            if ($next === $current) {
                break;
            }

            $forms[] = $current = $next;
        }

        foreach ($forms as $form) {
            foreach ([$form, stripcslashes($form)] as $text) {
                // 1 = a sensitive assignment; false = PCRE error: both mask (fail closed)
                if (preg_match(self::SENSITIVE_ASSIGNMENT, $text) !== 0) {
                    return self::MASK;
                }

                // quoted keys compared after JSON-unescaping ("pass\u0077ord": ...)
                $found = preg_match_all(self::QUOTED_KEY_ASSIGNMENT, $text, $keys);

                if ($found === false) {
                    return self::MASK;
                }

                foreach ($found ? $keys[1] : [] as $key) {
                    $decoded = json_decode('"' . $key . '"');

                    if (preg_match(self::SENSITIVE_PARAM, is_string($decoded) ? $decoded : $key) !== 0) {
                        return self::MASK;
                    }
                }
            }
        }

        // still encoded after the decode rounds: assume the worst
        if (preg_match('/%[0-9a-f]{2}/i', $current) !== 0 && preg_match(self::SENSITIVE_PARAM, $current) !== 0) {
            return self::MASK;
        }

        return $value;
    }

    /**
     * Masks every run of 32 or more hex characters (link tokens, md5/SHA hashes) and JSON Web Tokens.
     *
     * @param string $text Any text.
     * @return string The text with such runs replaced by MASK.
     */
    public static function maskHexRuns(string $text): string
    {
        // also JSON Web Tokens (header.payload.signature, the header always starting with eyJ)
        return (string)preg_replace(['/[A-Fa-f0-9]{32,}/', '/eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]*/'],
            self::MASK, $text);
    }

    /**
     * Escapes CR and LF so a value stays on its own line.
     *
     * @param string $text Any text.
     * @return string The text with "\r" and "\n" written as the two-character escapes.
     */
    public static function oneLine(string $text): string
    {
        return strtr($text, ["\r" => '\r', "\n" => '\n']);
    }

    /**
     * Lists cookie names, values masked.
     *
     * @param mixed $cookies The request's lcCookiesCollection (or null).
     * @return string "name: [redacted], ..."
     */
    private static function cookieNames($cookies): string
    {
        $all = is_object($cookies) && method_exists($cookies, 'getAll') ? $cookies->getAll() : null;
        $out = [];

        foreach ($all ? $all->getArrayCopy() : [] as $cookie) {
            if (is_object($cookie) && method_exists($cookie, 'getName')) {
                $out[] = self::oneLine((string)$cookie->getName()) . ': ' . self::MASK;
            }
        }

        return implode(', ', $out);
    }

    /**
     * Reads name => value pairs out of a Lightcast parameter collection.
     *
     * @param mixed $collection An lcArrayCollection of lcNameValuePair, an array, or null.
     * @return array name => value
     */
    private static function pairs($collection): array
    {
        if (is_array($collection)) {
            return $collection;
        }

        if (!is_object($collection) || !method_exists($collection, 'getAll')) {
            return [];
        }

        $all = $collection->getAll();
        $pairs = [];

        foreach ($all ? $all->getArrayCopy() : [] as $key => $pair) {
            if (is_object($pair) && method_exists($pair, 'getName')) {
                $pairs[$pair->getName()] = $pair->getValue();
            } else {
                $pairs[$key] = $pair;
            }
        }

        return $pairs;
    }
}
