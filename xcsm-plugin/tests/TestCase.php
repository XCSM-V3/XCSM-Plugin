<?php

namespace Xcsm\EnricherPlugin\Tests;

use Orchestra\Testbench\TestCase as OrchestraTestCase;

/**
 * Base TestCase
 *
 * @method \Illuminate\Testing\TestResponse postJson(string $uri, array $data = [], array $headers = [])
 * @method \Illuminate\Testing\TestResponse getJson(string $uri, array $headers = [])
 * @method \Illuminate\Testing\TestResponse get(string $uri, array $headers = [])
 * @method \Illuminate\Testing\TestResponse post(string $uri, array $data = [], array $headers = [])
 * @method $this assertDatabaseHas(string $table, array $data, string $connection = null)
 * @method $this assertDatabaseMissing(string $table, array $data, string $connection = null)
 * @method $this withoutMiddleware($middleware = null)
 */
abstract class TestCase extends OrchestraTestCase
{
    /**
     * Call artisan command and return code.
     * @param string $command
     * @param array $parameters
     * @return \Illuminate\Testing\PendingCommand|int
     */
    public function artisan($command, $parameters = [])
    {
        return parent::artisan($command, $parameters);
    }

    /**
     * Set the currently logged in user for the application.
     * @param \Illuminate\Contracts\Auth\Authenticatable $user
     * @param string|null $driver
     * @return void
     */
    public function be(\Illuminate\Contracts\Auth\Authenticatable $user, $driver = null)
    {
        parent::be($user, $driver);
    }

    /**
     * Call the given URI and return the Response.
     *
     * @param string $method
     * @param string $uri
     * @param array $parameters
     * @param array $cookies
     * @param array $files
     * @param array $server
     * @param string|null $content
     * @return \Illuminate\Testing\TestResponse
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /**
     * Seed a given database connection.
     * @param string $class
     * @return void
     */
    public function seed($class = 'DatabaseSeeder')
    {
        parent::seed($class);
    }
}
