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
 * @method getServerPort()
 * @method getPath()
 */
abstract class lcRequest extends lcResidentObj implements iProvidesCapabilities, Serializable,
    ArrayAccess, iKeyValueProvider, iDebuggable, iArrayable
{
    /**
     * @var lcArrayCollection
     */
    protected $params;

    protected $request_data;

    /**
     * @var string
     */
    protected $call_style;

    /**
     * @var array
     */
    protected $env;

    protected $sapi;

    protected $is_running_cli;
    protected $cli_path;

    protected $is_silent;

    public function shutdown()
    {
        parent::shutdown();
    }

    public function getCapabilities()
    {
        return [
            'request',
        ];
    }

    public function getDebugInfo(): array
    {
        return [
            'env' => $this->env,
            'sapi' => $this->sapi,
            'in_cli' => $this->is_running_cli,
        ];
    }

    public function getShortDebugInfo(): array
    {
        return [];
    }

    public function __toString()
    {
        // TODO: Fix this
        return "lcReqest: \n\n" .
            e($this->env, true) . "\n\n";
    }

    abstract public function getRequestContext();

    /*
     * Initialization of the Request
    */
    public function initialize()
    {
        parent::initialize();

        $this->call_style = $this->configuration['controller.call_style'];

        // request.trusted_proxies: the proxies allowed to set X-Forwarded-For and X-Forwarded-Proto (IPs or CIDR
        // ranges). false trusts none: use it when the web server resolves the client address and https itself (nginx
        // realip, HTTPS passed to PHP). An empty YAML list does not work for that: the configuration loader drops it
        // and the setting reads as not set. When not set, DEFAULT_TRUSTED_PROXIES applies.
        $trusted = $this->configuration['request.trusted_proxies'];

        if ($trusted !== null) {
            $this->trusted_proxies = array_values(array_filter(array_map('trim', (array)$trusted)));

            if (is_array($this->env)) {
                $this->env['REMOTE_ADDR'] = $this->_env('REMOTE_ADDR');
            }
        }
    }

    /**
     * Proxies trusted to set X-Forwarded-For and X-Forwarded-Proto when request.trusted_proxies is not configured:
     * loopback only (a reverse proxy on the same host). A proxy or load balancer on a private network must be
     * listed in request.trusted_proxies: trusting whole private networks by default let any machine on them, or
     * anything a web server hands over with a private address, choose the client address and the scheme.
     */
    const DEFAULT_TRUSTED_PROXIES = [
        '127.0.0.0/8', '::1/128',
    ];

    protected $trusted_proxies = self::DEFAULT_TRUSTED_PROXIES;

    /**
     * Resolves the client IP address.
     *
     * The X-Forwarded-For chain is read only when the connecting peer is a trusted proxy. It is then
     * walked from the right (the hop nearest to us), skipping trusted proxies; the first address that
     * is not trusted is the client. Headers a client can set itself (Client-IP, the leftmost
     * X-Forwarded-For entry) are never taken on trust, and the result is always a single address.
     *
     * @param string|null $peer The connecting peer (REMOTE_ADDR).
     * @param string|null $forwarded_for The X-Forwarded-For header.
     * @param array $trusted_proxies IPs or CIDR ranges.
     * @return string|null
     */
    public static function resolveClientIp($peer, $forwarded_for, array $trusted_proxies)
    {
        $peer = self::normalizeIp($peer);

        if (!$peer || !$forwarded_for || !self::ipInRanges($peer, $trusted_proxies)) {
            return $peer;
        }

        $chain = [];

        foreach (explode(',', (string)$forwarded_for) as $hop) {
            $hop = self::normalizeIp($hop);

            if ($hop) {
                $chain[] = $hop;
            }

            unset($hop);
        }

        for ($i = count($chain) - 1; $i >= 0; $i--) {
            if (!self::ipInRanges($chain[$i], $trusted_proxies)) {
                return $chain[$i];
            }
        }

        // every hop is in a trusted range (e.g. a client inside the private network): only the rightmost
        // entry is known to be genuine (our trusted peer appended it); anything left of it may have been
        // sent by the client itself
        return $chain ? $chain[count($chain) - 1] : $peer;
    }

    /**
     * A valid IP address without brackets or port, or null.
     *
     * @param string|null $ip
     * @return string|null
     */
    public static function normalizeIp($ip)
    {
        $ip = trim((string)$ip);

        if (preg_match('/^\[([0-9a-fA-F:.]+)\](?::\d+)?$/', $ip, $m)) {
            $ip = $m[1];
        } else if (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $ip, $m)) {
            $ip = $m[1];
        }

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }

    /**
     * Whether an IP address is in any of the given IPs or CIDR ranges (IPv4 and IPv6).
     *
     * @param string $ip
     * @param array $ranges
     * @return bool
     */
    public static function ipInRanges($ip, array $ranges)
    {
        $ip_bin = @inet_pton((string)$ip);

        if ($ip_bin === false) {
            return false;
        }

        foreach ($ranges as $range) {
            $parts = explode('/', (string)$range, 2);
            $net_bin = @inet_pton(trim($parts[0]));

            if ($net_bin === false || strlen($net_bin) !== strlen($ip_bin)) {
                continue;
            }

            $max_bits = strlen($ip_bin) * 8;
            $bits = isset($parts[1]) && $parts[1] !== '' ? (int)$parts[1] : $max_bits;

            if ($bits < 0 || $bits > $max_bits) {
                continue;
            }

            $bytes = intdiv($bits, 8);
            $rem = $bits % 8;

            if (substr($ip_bin, 0, $bytes) !== substr($net_bin, 0, $bytes)) {
                continue;
            }

            if ($rem) {
                $mask = (0xff << (8 - $rem)) & 0xff;

                if ((ord($ip_bin[$bytes]) & $mask) !== (ord($net_bin[$bytes]) & $mask)) {
                    continue;
                }
            }

            return true;
        }

        return false;
    }

    public function getAllKeys()
    {
        $keys = null;
        $p = $this->getParams();

        if ($p) {
            /** @var lcNameValuePair[] $pp */
            $pp = $p->getArrayCopy();
            $keys = [];

            foreach ($pp as $a) {
                $keys[] = $a->getName();
                unset($a);
            }

            unset($pp);
        }

        unset($p);

        return $keys;
    }

    #pragma mark - iKeyValueProvider

    public function getParams()
    {
        return $this->params;
    }

    public function setParams(lcArrayCollection $params)
    {
        $this->params = $params;
    }

    public function getValueForKey($key)
    {
        if (!$key) {
            throw new lcInvalidArgumentException('Invalid params');
        }

        return $this->getParam($key);
    }

    public function getParam($name)
    {
        return $this->params->get($name);
    }

    public function getIsSilent()
    {
        return $this->is_silent;
    }

    public function setIsSilent($is_silent = true)
    {
        $this->is_silent = $is_silent;
    }

    public function __call($method, ?array $params = null)
    {
        // search in environment if method has the form 'getServerSoftware = SERVER_SOFTWARE'
        $prefix = 'get';
        $prs = strlen($prefix);

        if (substr($method, 0, $prs) != $prefix) {
            parent::__call($method, $params);
        }

        $env = $this->env;

        $str = substr($method, $prs, strlen($method));
        $str = strtoupper(lcInflector::underscore($str));

        if (!isset($env[$str])) {
            return false;
            //return parent::__call($method, $params);
        }

        return $env[$str];
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($name)
    {
        if ($this->call_style == lcController::CALL_STYLE_REQRESP) {
            return isset($this->request_data[$name]) || $this->params->has($name);
        } else {
            return isset($this->env[$name]);
        }
    }

    /**
     * @param string $call_style
     */
    public function setCallStyle($call_style)
    {
        $this->call_style = $call_style;
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($name)
    {
        if ($this->call_style == lcController::CALL_STYLE_REQRESP) {
            return $this->request_data[$name] ?? $this->params->get($name);
        } else {
            return $this->env($name);
        }
    }

    public function env($name = false)
    {
        return isset($name) ? (isset($this->env[$name]) ? $this->env[$name] : null) : $this->env;
    }

    /*
     * Gets the Request parameters
    */

    public function toArray()
    {
        return (array)$this->getRequestData();
    }

    /*
     * Gets a single Request parameter by name
    */

    /**
     * @return mixed
     */
    public function getRequestData()
    {
        return $this->request_data;
    }

    /**
     * @param mixed $request_data
     * @return lcRequest
     */
    public function setRequestData($request_data)
    {
        $this->request_data = $request_data;
        return $this;
    }

    /*
     * Checks if Request has a parameter by its name
    */

    #[\ReturnTypeWillChange]
    public function offsetSet($name, $value)
    {
        throw new lcUnsupportedException('Changing env variables is not supported');
    }

    /*
     * sets the default request vars - before clearing globals
    */

    #[\ReturnTypeWillChange]
    public function offsetUnset($name)
    {
        throw new lcUnsupportedException('Changing env variables is not supported');
    }

    /*
     * Get the whole environment
    */

    public function hasParam($name)
    {
        return $this->params->get($name) ? true : false;
    }

    /*
     * PHP Value: SAPI
    */

    public function getEnv()
    {
        return $this->env;
    }

    public function getSapi()
    {
        return $this->sapi;
    }

    public function isInCli()
    {
        return $this->is_running_cli;
    }

    /*
     * PHP Value: PHP CLI Path
    */

    public function isRunningCli()
    {
        return $this->is_running_cli;
    }

    public function getCliPath()
    {
        return $this->cli_path;
    }

    public function getPort()
    {
        return $this->getServerPort();
    }

    /*
     * PHP Header: SystemRoot
    * Platform-Specific (Windows)
    */

    public function getPHPPath()
    {
        return $this->getPath();
    }

    /*
     * PHP Header: PATHEXT
    * Platform-Specific (Windows)
    */

    public function getSystemRoot()
    {
        return $this->env('SystemRoot');
    }

    public function getPathExt()
    {
        return $this->env('PATHEXT');
    }

    /*
     * PHP Header: WINDIR
    * Platform-Specific (Windows)
    */

    public function getHostname()
    {
        //return $this->env('SERVER_NAME');
        return $this->env('HTTP_HOST');
    }

    /*
     * PHP Header: PHP_SELF
    */

    public function getWinDir()
    {
        return $this->env('WINDIR');
    }

    public function getPHPSelf()
    {
        return $this->getPhpSelf();
    }

    public function serialize()
    {
        return serialize($this->__serialize());
    }

    /*
     * Provides access to Request
    * Environment.
    */

    public function unserialize($serialized)
    {
        $d = unserialize($serialized);
        $this->__unserialize(is_array($d) ? $d : []);
    }

    // used instead of serialize()/unserialize() on PHP 7.4+ (Serializable, kept for payloads in the old
    // "C:" format, is deprecated since PHP 8.1)
    public function __serialize(): array
    {
        return [$this->env];
    }

    public function __unserialize(array $data): void
    {
        [$this->env] = $data;
    }

    /*
     * Emulation for various vars -
    * before running the clear of global vars
    *
    */

    protected function beforeAttachRegisteredEvents()
    {
        parent::beforeAttachRegisteredEvents();

        // init default vars
        $this->sapi = lcSys::get_sapi();
        $this->is_running_cli = lcSys::isRunningCLI();

        // TODO: Deprecated - workaround this!
        //$this->cli_path = lcSys::getPhpCli();

        // initialize default environment
        $this->initializeEnvironment();
    }

    private function initializeEnvironment()
    {
        $this->env = [];

        if (!isset($_SERVER)) {
            throw new lcInvalidRequestException('Invalid server environment');
        }

        // fix specific handling of htaccess php redirection which for whatever reason does not work on some servers
        // (rewrites to index.php?/path). Opt-in (LC_QUERY_STRING_PATH=1 in the server environment): with
        // register_argc_argv on, any client could send GET /?/admin/... and have it routed as /admin/...,
        // past web server rules that only see the real path.
        $query_string_path = (isset($_SERVER['LC_QUERY_STRING_PATH']) && $_SERVER['LC_QUERY_STRING_PATH']) ||
            getenv('LC_QUERY_STRING_PATH');

        if ($query_string_path && isset($_SERVER['argv']) && $_SERVER['argv']) {
            $p1 = $_SERVER['argv'][0];
            $server_qstr = isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : null;

            if ($server_qstr && $server_qstr[0] == '/') {
                $requst_uri = $this->_env('REQUEST_URI');
                $pout = @parse_url($requst_uri);

                if ($pout) {
                    $query_string = (isset($pout['query']) ? '?' . $pout['query'] : '');
                    $_SERVER['ORIGINAL_REQUEST_URI'] = $requst_uri;
                    $_SERVER['REQUEST_URI'] = $p1 . $query_string;
                    $_SERVER['ORIGINAL_QUERY_STRING'] = $server_qstr;
                    $_SERVER['QUERY_STRING'] = $query_string;
                }
            }
        }

        // fix broken HTTP_AUTHORIZATION for phpfcgi
        if (!isset($_SERVER['PHP_AUTH_USER'])) {
            if (isset($_SERVER['Authorization']) && (strlen($_SERVER['Authorization']) > 0)) {
                [$_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']] = explode(':', base64_decode(substr($_SERVER['Authorization'], 6)));
                if (strlen($_SERVER['PHP_AUTH_USER']) == 0 || strlen($_SERVER['PHP_AUTH_PW']) == 0) {
                    unset($_SERVER['PHP_AUTH_USER']);
                    unset($_SERVER['PHP_AUTH_PW']);
                }
            }
        }

        // merge all
        $merged_env_vars = array_merge((array)$_SERVER, (array)$_ENV/*, (array)$_REQUEST* fixed in 1.4 - not valid to merge it here*/);

        // force the following vars which are always required
        $merged_env_vars['SCRIPT_FILENAME'] = isset($merged_env_vars['SCRIPT_FILENAME']) ? $merged_env_vars['SCRIPT_FILENAME'] : null;
        $merged_env_vars['DOCUMENT_ROOT'] = isset($merged_env_vars['DOCUMENT_ROOT']) ? $merged_env_vars['DOCUMENT_ROOT'] : null;
        $merged_env_vars['PHP_SELF'] = isset($merged_env_vars['PHP_SELF']) ? $merged_env_vars['PHP_SELF'] : null;
        $merged_env_vars['CGI_MODE'] = isset($merged_env_vars['CGI_MODE']) ? $merged_env_vars['CGI_MODE'] : null;
        $merged_env_vars['HTTP_BASE'] = isset($merged_env_vars['HTTP_BASE']) ? $merged_env_vars['HTTP_BASE'] : null;
        $merged_env_vars['PATH_INFO'] = isset($merged_env_vars['PATH_INFO']) ? $merged_env_vars['PATH_INFO'] : null;
        $merged_env_vars['SCRIPT_URL'] = isset($merged_env_vars['SCRIPT_URL']) ? $merged_env_vars['SCRIPT_URL'] : null;
        $merged_env_vars['REMOTE_ADDR_REAL'] = null; // computed by _env(): the connecting peer

        foreach ($merged_env_vars as $key => $val) {
            $this->env[$key] = $this->_env($key);
            unset($key, $val);
        }
    }

    private function _env($key)
    {
        $val = null;

        if ($key == 'HTTPS') {
            if (isset($_SERVER) && !empty($_SERVER)) {
                return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on');
            } else {
                return (strpos($this->_env('SCRIPT_URI'), 'https://') === 0);
            }
        } else if ($key == 'SCRIPT_NAME') {
            if ($this->_env('CGI_MODE') && isset($_ENV['SCRIPT_URL'])) {
                $key = 'SCRIPT_URL';
            }
        }

        if (isset($_SERVER[$key])) {
            $val = $_SERVER[$key];
        } else if (isset($_ENV[$key])) {
            $val = $_ENV[$key];
        } /* not valid to merge it here! fixed in lc 1.4 - elseif (isset($_REQUEST[$key]))
		{
			$val = $_REQUEST[$key];
		}*/
        else if (getenv($key) !== false) {
            $val = getenv($key);
        }

        if ($key == 'REMOTE_ADDR_REAL') {
            // the address of the connecting peer (the proxy, when behind one)
            $val = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null;
        } else if ($key == 'REMOTE_ADDR') {
            // the client address: X-Forwarded-For is used only when the peer is a trusted proxy
            $val = self::resolveClientIp(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null,
                $this->_env('HTTP_X_FORWARDED_FOR'), $this->trusted_proxies);
        }

        if ($val) {
            return $val;
        }

        switch ($key) {
            case 'SCRIPT_FILENAME':
                if (defined('SERVER_IIS') && SERVER_IIS === true) {
                    return str_replace('\\\\', '\\', $this->_env('PATH_TRANSLATED'));
                }
                break;
            case 'DOCUMENT_ROOT':
                $offset = 0;
                if (!strpos($this->_env('SCRIPT_NAME'), '.php')) {
                    $offset = 4;
                }
                return substr($this->_env('SCRIPT_FILENAME'), 0,
                    strlen($this->_env('SCRIPT_FILENAME')) - (strlen($this->env('SCRIPT_NAME')) + $offset));
            case 'PHP_SELF':
                return r($this->_env('DOCUMENT_ROOT'), '', $this->_env('SCRIPT_FILENAME'));
            case 'CGI_MODE':
                return (substr(php_sapi_name(), 0, 3) == 'cgi');
            case 'HTTP_BASE':
                return preg_replace('/^([^.])*/i', '', (string)$this->_env('HTTP_HOST'));
            case 'PATH_INFO':

                $request_uri = $this->_env('REQUEST_URI');

                if ($request_uri) {
                    // separate params from url
                    if ($t = strpos($request_uri, '?')) {
                        $request_uri = substr($request_uri, 0, $t);
                    } else if ($t = strpos($request_uri, '&')) {
                        $request_uri = substr($request_uri, 0, $t);
                    } else if ($t = strpos($request_uri, '#')) {
                        $request_uri = substr($request_uri, 0, $t);
                    }

                    unset($t);
                }

                return $request_uri;
            case 'SCRIPT_URL':
                return isset($_SERVER['SCRIPT_URL']) ? $_SERVER['SCRIPT_URL'] : $this->_env('REQUEST_URI');
        }

        return $val;
    }
}
