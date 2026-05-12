<?php
require 'vendor/autoload.php';

$test = new class('test') extends \Orchestra\Testbench\TestCase {
    public function artisan($command, $parameters = []) {
        return parent::artisan($command, $parameters);
    }
};
echo "OK\n";
