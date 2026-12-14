<?php

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

require dirname(__DIR__).'/vendor/autoload.php';

// O .env local não é lido: os testes valem o mesmo em qualquer máquina.
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';

$application = new Application(new Kernel('test', true));
$application->setAutoExit(false);

foreach ([
    ['command' => 'doctrine:database:drop', '--if-exists' => true, '--force' => true],
    ['command' => 'doctrine:database:create'],
    ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true],
] as $command) {
    $output = new BufferedOutput();

    if (0 !== $application->run(new ArrayInput($command), $output)) {
        fwrite(\STDERR, $output->fetch());
        exit(1);
    }
}
