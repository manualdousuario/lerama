<?php

namespace App\Cache;

use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Trabalho feito depois que a resposta já saiu (ou o comando terminou).
 */
#[AsEventListener(KernelEvents::TERMINATE, 'run')]
#[AsEventListener(ConsoleEvents::TERMINATE, 'run')]
final class DeferredTasks implements ResetInterface
{
    /** @var array<string, \Closure> */
    private array $tasks = [];

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * Tarefas com a mesma chave rodam uma vez só.
     */
    public function add(string $key, \Closure $task): void
    {
        $this->tasks[$key] = $task;
    }

    public function run(): void
    {
        while ($this->tasks) {
            $key = array_key_first($this->tasks);
            $task = $this->tasks[$key];
            unset($this->tasks[$key]);

            try {
                $task();
            } catch (\Throwable $e) {
                $this->logger->error('Deferred task "{key}" failed: {message}', ['key' => $key, 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }
    }

    public function reset(): void
    {
        $this->tasks = [];
    }
}
