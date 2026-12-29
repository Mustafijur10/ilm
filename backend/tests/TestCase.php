<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Loads roles and the catalog once per run; each test then rolls back its own changes. */
    protected $seed = true;

    /** Forgets who the previous request belonged to, as a new browser would. */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::actingAs($user, $guard ?? 'web');
    }
}
