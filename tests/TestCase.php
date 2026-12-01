<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    //

    /** Switching user inside one test: start a fresh "device" so the old session's password check doesn't carry over. */
    public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        if ($this->app->bound('session.store')) $this->app['session.store']->forget('password_hash_web');
        return parent::actingAs($user, $guard);
    }
}
