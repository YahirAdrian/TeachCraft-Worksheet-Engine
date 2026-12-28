<?php

namespace TeachCraft\Cli;

use Dotenv\Dotenv;
use Symfony\Component\Console\Application as ConsoleApplication;
use TeachCraft\Cli\Command\GenerateCommand;
use TeachCraft\Cli\Command\InspectCommand;
use TeachCraft\Cli\Command\RenderCommand;

final class Application extends ConsoleApplication
{
    public const VERSION = '0.1.0';

    public function __construct()
    {
        // Optional cli/.env; variables already set in the environment take precedence.
        Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

        parent::__construct('teachcraft', self::VERSION);

        // Exceptions are handled in bin/teachcraft so that each kind maps to its exit code.
        $this->setCatchExceptions(false);

        $this->addCommands([
            new GenerateCommand(),
            new InspectCommand(),
            new RenderCommand(),
        ]);
    }
}
