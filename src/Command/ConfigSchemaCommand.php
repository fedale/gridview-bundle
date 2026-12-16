<?php

namespace Fedale\GridviewBundle\Command;

use Fedale\GridviewBundle\Grid\Options\GridConfigJsonSchema;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints or writes the JSON Schema of config/packages/gridview.yaml. The bundle
 * ships the same file under resources/schema/; the command is for an application
 * that would rather keep a copy in its own repository than point the editor
 * into vendor/.
 */
#[AsCommand(name: 'gridview:config-schema', description: 'Print the JSON Schema of the fedale_gridview YAML configuration, for editor completion and validation')]
class ConfigSchemaCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Write the schema to this file instead of printing it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $schema = GridConfigJsonSchema::encode();

        $file = $input->getOption('output');
        if (!\is_string($file)) {
            $output->write($schema);

            return Command::SUCCESS;
        }

        $dir = \dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0o777, true) && !is_dir($dir)) {
            $output->writeln(sprintf('<error>Cannot create the directory "%s".</error>', $dir));

            return Command::FAILURE;
        }
        if (file_put_contents($file, $schema) === false) {
            $output->writeln(sprintf('<error>Cannot write the schema to "%s".</error>', $file));

            return Command::FAILURE;
        }
        $output->writeln(sprintf('Schema written to <info>%s</info>.', $file));

        return Command::SUCCESS;
    }
}
