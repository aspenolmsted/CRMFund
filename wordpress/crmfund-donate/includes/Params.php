<?php

namespace Alliance\CrmFund;

defined('ABSPATH') || exit;

class Params
{
    private array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function get(string $key, $default = null)
    {
        return isset($this->data[$key]) && $this->data[$key] !== '' ? $this->data[$key] : $default;
    }
}
