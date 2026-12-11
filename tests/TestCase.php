<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Seed reference data (states, permissions) before each test that refreshes the database.
     */
    protected bool $seed = true;
}
