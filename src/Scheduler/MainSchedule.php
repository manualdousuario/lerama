<?php

namespace App\Scheduler;

use Symfony\Component\Process\Messenger\RunProcessMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Consumida por "messenger:consume scheduler_default", uma tarefa por vez.
 * Estado e trava estão em config/packages/scheduler.yaml.
 *
 * Cada tarefa roda em um processo próprio, para devolver ao sistema a memória
 * que o GD e os feeds grandes consomem.
 */
#[AsSchedule]
final class MainSchedule implements ScheduleProviderInterface
{
    private ?Schedule $schedule = null;

    public function __construct(private readonly string $projectDir)
    {
    }

    public function getSchedule(): Schedule
    {
        return $this->schedule ??= (new Schedule())->with(
            // A coluna next_fetch_at decide quais feeds estão na vez; cada um é
            // buscado uma vez por dia, então 15 a cada 5 minutos sobram.
            RecurringMessage::cron('*/5 * * * *', $this->command('feed:process')),
            RecurringMessage::cron('*/5 * * * *', $this->command('image:extract', '200')),
            RecurringMessage::cron('0 0 * * *', $this->command('feed:check-status')),
            // Para uma limpeza do cache não deixar o próximo visitante esperando.
            RecurringMessage::cron('*/15 * * * *', $this->command('cache:warm')),
            // O cache em disco não apaga sozinho o que venceu.
            RecurringMessage::cron('30 3 * * *', $this->command('cache:pool:prune')),
        );
    }

    private function command(string ...$arguments): RunProcessMessage
    {
        return new RunProcessMessage(
            [\PHP_BINARY, $this->projectDir.'/bin/console', ...$arguments, '--no-interaction'],
            $this->projectDir,
            timeout: null,
        );
    }
}
