<?php
/**
 * PHPUnit bootstrap file for Unit Tests
 * 
 * Unit tests should not depend on WordPress and test isolated functionality.
 */

// Composer autoloader
if (file_exists(dirname(__DIR__) . '/vendor/autoload.php')) {
    require_once dirname(__DIR__) . '/vendor/autoload.php';
}

// Initialize Brain Monkey for mocking WordPress functions in unit tests
\Brain\Monkey\setUp();