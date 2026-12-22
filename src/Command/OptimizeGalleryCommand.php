<?php

namespace Sovic\Cms\Command;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Sovic\Cms\Entity\Gallery;
use Sovic\Cms\Gallery\Optimizer\GalleryOptimizer;
use Sovic\Cms\Gallery\Optimizer\GalleryOptimizerLockedException;
use Sovic\Cms\Gallery\Optimizer\ImageOptimizeStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'gallery:optimize',
    description: 'Optimize gallery images (downscale, recompress), overwrites the original files.',
)]
class OptimizeGalleryCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GalleryOptimizer       $galleryOptimizer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('gallery-id', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Gallery ID(s)');
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Process also images already optimized');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report the results, nothing is written');
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Max images per gallery');
        $this->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not ask for confirmation');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');
        $limit = $input->getOption('limit') !== null ? max(1, (int) $input->getOption('limit')) : null;

        $missingTools = array_keys(array_filter($this->galleryOptimizer->getAvailableTools(), static fn (bool $ok) => !$ok));
        if ($missingTools !== []) {
            $io->warning('Not installed, skipped: ' . implode(', ', $missingTools) . '. Imagick only for those formats.');
        }

        $config = $this->galleryOptimizer->getConfig();
        $io->writeln(sprintf(
            'Max %d × %d px, JPEG %d, WebP %d, PNG %s, EXIF %s',
            $config->maxWidth,
            $config->maxHeight,
            $config->jpegQuality,
            $config->webpQuality,
            $config->pngLossy ? $config->pngQualityMin . '-' . $config->pngQualityMax : 'lossless',
            $config->keepExif ? 'kept' : 'removed',
        ));

        /** @var EntityRepository<Gallery> $repo */
        $repo = $this->entityManager->getRepository(Gallery::class);

        /** @var int[] $galleryIds */
        $galleryIds = [];
        $pendingTotal = 0;
        foreach ((array) $input->getArgument('gallery-id') as $id) {
            $gallery = $repo->find((int) $id);
            if ($gallery === null) {
                $io->error('Gallery ' . $id . ' not found.');

                return Command::FAILURE;
            }
            $pending = $this->galleryOptimizer->countPending($gallery, $force);
            $pendingTotal += $limit !== null ? min($limit, $pending) : $pending;
            $galleryIds[] = $gallery->getId();
            $io->writeln(sprintf('Gallery %d (%s %d, %s): %d images', $gallery->getId(), $gallery->getModel(), $gallery->getModelId(), $gallery->getName(), $pending));
        }

        if ($pendingTotal === 0) {
            $io->success('Nothing to optimize.');

            return Command::SUCCESS;
        }

        if (!$dryRun && !$input->getOption('yes')) {
            $question = sprintf('Optimize %d images? The original files are overwritten, this cannot be undone.', $pendingTotal);
            if (!$io->confirm($question, false)) {
                $io->writeln('Canceled.');

                return Command::SUCCESS;
            }
        }

        $savedTotal = 0;
        $failedTotal = 0;
        foreach ($galleryIds as $galleryId) {
            // reloaded, the entity manager is cleared after each batch
            $gallery = $repo->find($galleryId);
            if ($gallery === null) {
                continue;
            }
            $afterId = null;
            $processed = 0;
            do {
                $batchSize = $limit !== null ? min($config->batchSize, $limit - $processed) : $config->batchSize;
                try {
                    $batch = $this->galleryOptimizer->optimizeBatch($gallery, $afterId, $batchSize, $force, $dryRun);
                } catch (GalleryOptimizerLockedException) {
                    $io->error('Gallery ' . $gallery->getId() . ' is being optimized by another process.');

                    return Command::FAILURE;
                }

                foreach ($batch->items as $itemId => $result) {
                    $io->writeln(sprintf(
                        '  #%d %s%s %s → %s%s',
                        $itemId,
                        $result->status->value,
                        $result->message ? ' (' . $result->message . ')' : '',
                        $result->sizeBefore !== null ? Helper::formatMemory($result->sizeBefore) : '-',
                        $result->sizeAfter !== null ? Helper::formatMemory($result->sizeAfter) : '-',
                        $result->resized ? sprintf(', %d × %d px', $result->width, $result->height) : '',
                    ));
                    if ($result->status === ImageOptimizeStatus::Failed) {
                        $failedTotal++;
                    }
                }
                $savedTotal += $batch->getSavedBytes();
                $processed += count($batch->items);
                $afterId = $batch->lastId;

                // free the processed entities, long galleries
                $this->entityManager->clear();
                $gallery = $repo->find($galleryId);
            } while ($gallery !== null && $batch->items !== [] && $batch->pending > 0 && ($limit === null || $processed < $limit));
        }

        $message = sprintf('%s %s.', $dryRun ? 'Would save' : 'Saved', Helper::formatMemory($savedTotal));
        if ($failedTotal > 0) {
            $io->warning($message . ' Failed: ' . $failedTotal . ', see the log.');

            return Command::FAILURE;
        }
        $io->success($message);

        return Command::SUCCESS;
    }
}
