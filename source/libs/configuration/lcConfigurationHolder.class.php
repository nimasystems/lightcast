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

class lcConfigurationHolder extends lcObj implements ArrayAccess, Serializable
{
    private $config_namespaces;
    private $idx;

    public function getNamespaces()
    {
        if (!$this->config_namespaces) {
            return null;
        }

        return array_keys($this->config_namespaces);
    }

    public function getAll()
    {
        return $this->config_namespaces;
    }

    public function get($namespace, $name)
    {
        return isset($this->config_namespaces[$namespace]) && isset($this->config_namespaces[$namespace][$name]) ? $this->config_namespaces[$namespace][$name] : null;
    }

    public function set($namespace, $name, $value = null)
    {
        if (!isset($this->config_namespaces[$namespace], $this->config_namespaces[$namespace][$name])) {
            $this->config_namespaces[$namespace][$name] = $value;
        } else {
            $this->config_namespaces[$namespace][$name] = $value;
        }

        $this->idx[$namespace . '.' . $name] = [
            $namespace,
            $name,
        ];

        return true;
    }

    public function setNamespace($namespace, ?array $values = null)
    {
        $this->config_namespaces[$namespace] = $values ? $values : [];

        if (null !== $values) {
            foreach ($values as $key => $val) {
                $this->idx[$namespace . '.' . $key] = [
                    $namespace,
                    $key,
                ];

                unset($key, $val);
            }
        }
    }

    public function remove($namespace, $name)
    {
        if (!isset($this->config_namespaces[$namespace])) {
            return;
        }

        unset($this->config_namespaces[$namespace], $this->idx[$namespace . '.' . $name]);
    }

    public function clear()
    {
        $this->config_namespaces = null;
        $this->idx = null;
    }

    public function getNamespace($namespace)
    {
        return isset($this->config_namespaces[$namespace]) ? $this->config_namespaces[$namespace] : null;
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($short_config_name)
    {
        if (!$this->offsetExists($short_config_name)) {
            return null;
        }

        return $this->config_namespaces[$this->idx[$short_config_name][0]][$this->idx[$short_config_name][1]];
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($short_config_name)
    {
        if (!isset($this->idx[$short_config_name])) {
            return false;
        }

        return true;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($short_config_name, $value)
    {
        return false;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($short_config_name)
    {
        return false;
    }

    public function serialize()
    {
        return serialize($this->__serialize());
    }

    public function unserialize($serialized)
    {
        $this->__unserialize((array)unserialize($serialized));
    }

    // used instead of serialize()/unserialize() on PHP 7.4+ (Serializable, kept for payloads in the old
    // "C:" format, is deprecated since PHP 8.1)
    public function __serialize(): array
    {
        return [
            $this->config_namespaces,
            $this->idx,
        ];
    }

    public function __unserialize(array $data): void
    {
        list($this->config_namespaces, $this->idx) = $data;
    }

}
