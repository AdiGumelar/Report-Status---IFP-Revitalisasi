<?php

// Prevent Symfony/Laravel from stripping "/api" as baseUrl when executed from api/index.php.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = realpath(__DIR__.'/../public/index.php') ?: __DIR__.'/../public/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['ORIG_SCRIPT_NAME'] = '/index.php';

// Forward Vercel requests to Laravel's front controller.
require __DIR__.'/../public/index.php';
