<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Command;

use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSynchronizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'akawaka:opensearch:synonyms:sync',
    description: 'Applies the synonyms defined in the administration to the live indices, without reindexing the products.',
)]
final class SyncSynonymsCommand extends Command
{
    public function __construct(private readonly SynonymSynchronizer $synchronizer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('channel', null, InputOption::VALUE_REQUIRED, 'Only synchronize this channel code')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Only synchronize this locale code')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Update the indices even when their synonyms are already up to date')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var ?string $channel */
        $channel = $input->getOption('channel');
        /** @var ?string $locale */
        $locale = $input->getOption('locale');

        $results = $this->synchronizer->sync($channel, $locale, (bool) $input->getOption('force'));

        if ([] === $results) {
            $io->warning('Nothing to synchronize: no channel/locale matches the given options.');

            return Command::FAILURE;
        }

        $io->table(
            ['Alias', 'Status', 'Rules'],
            array_map(static fn ($result): array => [$result->alias, $result->status, $result->rules], $results),
        );

        foreach ($results as $result) {
            if ('missing' === $result->status) {
                $io->note(sprintf('"%s" has no index yet: run akawaka:opensearch:reindex.', $result->alias));
            }
        }

        $io->success('Synonyms synchronized.');

        return Command::SUCCESS;
    }
}
