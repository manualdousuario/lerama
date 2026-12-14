<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /** Nomes de ambiente das versões 4.x, ainda presentes em instalações Docker. */
    private const LEGACY_ENVIRONMENTS = ['production' => 'prod', 'local' => 'dev', 'testing' => 'test'];

    public function __construct(string $environment, bool $debug)
    {
        // O banco guarda datas em UTC, sem fuso.
        date_default_timezone_set('UTC');

        parent::__construct(self::LEGACY_ENVIRONMENTS[$environment] ?? $environment, $debug);
    }

    /**
     * Sessões, cache de conteúdo e limites, que precisam sobreviver a um cache:clear.
     */
    public function getShareDir(): string
    {
        return $this->getProjectDir().'/var/share/'.$this->environment;
    }

    /**
     * @return list<string>
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
