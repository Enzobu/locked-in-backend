<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Console;

use App\Device\Infrastructure\WebSocket\Server\LockerWebSocketDaemon;
use React\EventLoop\Loop;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Long-running WebSocket server the locker boards connect to. It delivers the
 * commands pushed to Redis by the API (WebSocketLockerGateway) and hands the
 * answers back. Run it under a supervisor (Docker restart policy, systemd):
 *
 *   php bin/console app:locker:ws-server -vv
 *
 * See docs/locker-websocket.md.
 */
#[AsCommand(
    name: 'app:locker:ws-server',
    description: 'Run the WebSocket server the locker devices connect to',
)]
final class LockerWebSocketServerCommand extends Command
{
    public function __construct(
        private readonly LockerWebSocketDaemon $daemon,
        #[Autowire('%env(LOCKER_WS_LISTEN)%')]
        private readonly string $defaultListenAddress,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'listen',
            null,
            InputOption::VALUE_REQUIRED,
            'Address to listen on (host:port), defaults to LOCKER_WS_LISTEN',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $listen = $input->getOption('listen');
        $listen = \is_string($listen) && $listen !== '' ? $listen : $this->defaultListenAddress;

        $loop = Loop::get();
        $stop = $this->daemon->start($listen, $loop);

        // Graceful stop needs ext-pcntl; without it, SIGTERM ends the process
        // and the devices simply reconnect.
        if (\function_exists('pcntl_signal')) {
            $onSignal = function () use (&$onSignal, $loop, $stop): void {
                foreach ([\SIGTERM, \SIGINT] as $signal) {
                    $loop->removeSignal($signal, $onSignal);
                }
                $stop();
            };
            $loop->addSignal(\SIGTERM, $onSignal);
            $loop->addSignal(\SIGINT, $onSignal);
        }

        $output->writeln(\sprintf('<info>Locker WebSocket server listening on %s.</info>', $listen), OutputInterface::VERBOSITY_VERBOSE);
        $loop->run();

        return Command::SUCCESS;
    }
}
