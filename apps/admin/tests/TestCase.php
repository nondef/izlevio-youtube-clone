<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test istekleri varsayılan olarak İngilizce tarayıcı gibi gelir; panel Türkçe test edilir
        $this->withHeader('Accept-Language', 'tr');
    }
}
