<?php

use App\Kernel;

// O .env é opcional: no Docker tudo vem de variáveis de ambiente.
$_SERVER['APP_RUNTIME_OPTIONS']['disable_dotenv'] = !is_file(dirname(__DIR__).'/.env');

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
