<?php

use App\Kernel;

// Increase memory limit for large file uploads during local development
@ini_set('memory_limit', '512M');
// Prevent vendor deprecation notices from being sent before headers.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
