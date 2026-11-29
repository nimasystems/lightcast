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

class lcCookie extends lcObj
{
    const DEFAULT_PATH = '/';

    const SAMESITE_LAX = 'Lax';
    const SAMESITE_STRICT = 'Strict';
    const SAMESITE_NONE = 'None';

    protected $name;
    protected $value;
    protected $path;
    protected $domain;
    protected $expires;
    protected $secure;
    protected $httponly;
    /** @var string|null Lax, Strict or None; null sends no SameSite attribute */
    protected $samesite;

    public function __construct($name, $value = null, $path = self::DEFAULT_PATH, $domain = null, $expires = null, $secure = false,
                                $httponly = false, $samesite = null)
    {
        parent::__construct();

        $name = (string)$name;
        // $value can be an array?
        $value = isset($value) ? $value : null;
        $path = isset($path) ? (string)$path : self::DEFAULT_PATH;
        $domain = isset($domain) ? (string)$domain : null;
        $expires = isset($expires) ? (int)$expires : null;
        $secure = isset($secure) ? (bool)$secure : false;

        $this->name = $name;
        $this->value = $value;
        $this->path = $path;
        $this->domain = $domain;
        $this->expires = $expires;
        $this->secure = $secure;
        $this->httponly = (bool)$httponly;
        $this->setSameSite($samesite);
    }

    public function getName()
    {
        return $this->name;
    }

    public function setName($name)
    {
        $this->name = $name;
    }

    public function getValue()
    {
        return $this->value;
    }

    public function setValue($value)
    {
        $this->value = $value;
    }

    public function getPath()
    {
        return $this->path;
    }

    public function setPath($path)
    {
        $this->path = $path;
    }

    public function getDomain()
    {
        return $this->domain;
    }

    public function setDomain($domain)
    {
        $this->domain = $domain;
    }

    public function getExpiration()
    {
        return $this->expires;
    }

    public function isSecure()
    {
        return $this->secure;
    }

    public function setSecure($secure)
    {
        $this->secure = $secure;
    }

    public function isHttpOnly()
    {
        return $this->httponly;
    }

    public function setHttpOnly($httponly)
    {
        $this->httponly = (bool)$httponly;
    }

    public function getSameSite()
    {
        return $this->samesite;
    }

    /**
     * @param string|null $samesite Lax, Strict or None (case-insensitive); null or '' sends no attribute.
     * @throws lcInvalidArgumentException on any other value
     */
    public function setSameSite($samesite)
    {
        $samesite = $samesite !== null ? ucfirst(strtolower(trim((string)$samesite))) : '';

        if ($samesite !== '' && !in_array($samesite, [self::SAMESITE_LAX, self::SAMESITE_STRICT, self::SAMESITE_NONE], true)) {
            throw new lcInvalidArgumentException('Invalid SameSite value: ' . $samesite);
        }

        $this->samesite = $samesite !== '' ? $samesite : null;
    }

    public function setExpiration($expires)
    {
        $this->expires = (int)$expires;
    }

    public function __toString()
    {
        return "lcCookie: \n" .
            "Name: " . $this->name . "\n" .
            "Value: " . $this->value . "\n" .
            "Path: " . $this->path . "\n" .
            "Domain: " . $this->domain . "\n" .
            "Expires: " . $this->expires . "\n" .
            "Is Secure: " . $this->secure . "\n" .
            "HttpOnly: " . $this->httponly . "\n" .
            "SameSite: " . $this->samesite . "\n\n";
    }
}
