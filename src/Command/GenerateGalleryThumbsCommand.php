<?php

namespace Sovic\Cms\Command;

use Doctrine\ORM\EntityManagerInterface;
use Sovic\Cms\Entity\Gallery;
use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Gallery\Thumb\GalleryThumbGenerator;
use Sovic\Cms\Repository\GalleryItemRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'gallery:generate-thumbs',
    description: 'Generate missing thumbnails of gallery images, newest first.',
)]
class GenerateGalleryThumbsCommand extends Command
{
    private const int ChunkSize = 20;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GalleryThumbGenerator  $galleryThumbGenerator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Max images processed', '100');
        $this->addOption('before-id', null, InputOption::VALUE_REQUIRED, 'Start below this gallery item id (continue a previous run)');
        $this->addOption('gallery', null, InputOption::VALUE_REQUIRED, 'Only this gallery id');
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Regenerate also existing thumbnails (e.g. after changing the size)');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only list the images, nothing is written');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = max(1, (int) $input->getOption('limit'));
        $beforeId = $input->getOption('before-id') !== null ? (int) $input->getOption('before-id') : null;
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');

        $galleryId = $input->getOption('gallery') !== null ? (int) $input->getOption('gallery') : null;
        if ($galleryId !== null && $this->loadGallery($galleryId) === null) {
            $io->error('Gallery ' . $galleryId . ' not found.');

            return Command::FAILURE;
        }

        $config = $this->galleryThumbGenerator->getConfig();
        $io->writeln(sprintf(
            'Thumbnail %d × %d px, JPEG %d, WebP %d, sharpen %s, EXIF %s',
            $config->maxWidth,
            $config->maxHeight,
            $config->jpegQuality,
            $config->webpQuality,
            $config->sharpen ? 'yes' : 'no',
            $config->keepExif ? 'kept' : 'removed',
        ));

        $repo = $this->getRepository();
        $total = $repo->countMissingThumbs($galleryId !== null ? $this->loadGallery($galleryId) : null, $beforeId, $force);
        $io->writeln(sprintf('%s: %d, processing at most %d.', $force ? 'Images' : 'Images without a thumbnail', $total, $limit));
        if ($total === 0) {
            $io->success('Nothing to generate.');

            return Command::SUCCESS;
        }

        $processed = 0;
        $failed = 0;
        $lastId = $beforeId;
        while ($processed < $limit) {
            // reloaded, the entity manager is cleared after each chunk
            $gallery = $galleryId !== null ? $this->loadGallery($galleryId) : null;
            $items = $this->getRepository()->findMissingThumbs($gallery, $lastId, min(self::ChunkSize, $limit - $processed), $force);
            if ($items === []) {
                break;
            }

            foreach ($items as $item) {
                $lastId = $item->getId();
                $processed++;
                if ($dryRun) {
                    $io->writeln(sprintf('  #%d %s', $item->getId(), $item->getPath()));
                    continue;
                }

                $error = $this->galleryThumbGenerator->generateForItem($item);
                if ($error !== null) {
                    $failed++;
                }
                $io->writeln(sprintf('  #%d %s', $item->getId(), $error === null ? 'generated' : 'failed (' . $error . ')'));
            }

            // free the processed entities, long runs
            $this->entityManager->clear();
        }

        $io->writeln(sprintf('Last id: %d (continue with --before-id=%d)', $lastId, $lastId));
        if ($failed > 0) {
            $io->warning(sprintf('Processed %d, failed %d, see the log.', $processed, $failed));

            return Command::FAILURE;
        }
        $io->success(sprintf('%s %d.', $dryRun ? 'Would generate' : 'Generated', $processed));

        return Command::SUCCESS;
    }

    private function loadGallery(int $id): ?Gallery
    {
        return $this->entityManager->find(Gallery::class, $id);
    }

    private function getRepository(): GalleryItemRepository
    {
        /** @var GalleryItemRepository $repo */
        $repo = $this->entityManager->getRepository(GalleryItem::class);

        return $repo;
    }
}
