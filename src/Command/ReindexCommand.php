<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Command;

use AKAWAKA\SyliusOpenSearchPlugin\Indexer\ProductReindexer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'akawaka:opensearch:reindex',
    description: 'Rebuilds the OpenSearch product indices (one per channel and locale) and switches the aliases without downtime.',
)]
final class ReindexCommand extends Command
{
    public function __construct(private readonly ProductReindexer $reindexer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('channel', null, InputOption::VALUE_REQUIRED, 'Only reindex this channel code')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Only reindex this locale code')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var ?string $channel */
        $channel = $input->getOption('channel');
        /** @var ?string $locale */
        $locale = $input->getOption('locale');

        $results = $this->reindexer->reindex(
            $channel,
            $locale,
            static function (string $alias, int $indexed) use ($io): void {
                if ($io->isVerbose()) {
                    $io->writeln(sprintf('  <comment>%s</comment>: %d document(s) indexed', $alias, $indexed));
                }
            },
        );

        if ([] === $results) {
            $io->warning('Nothing to reindex: no channel/locale matches the given options.');

            return Command::FAILURE;
        }

        $io->table(
            ['Alias', 'Index', 'Documents', 'Removed indices'],
            array_map(
                static fn ($result): array => [$result->alias, $result->index, $result->documents, implode(', ', $result->removedIndices) ?: '-'],
                $results,
            ),
        );
        $io->success(sprintf('%d index(es) rebuilt.', count($results)));

        return Command::SUCCESS;
    }
}
