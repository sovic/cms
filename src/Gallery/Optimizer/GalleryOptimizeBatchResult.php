<?php

namespace Sovic\Cms\Gallery\Optimizer;

final readonly class GalleryOptimizeBatchResult
{
    /**
     * @param array<int, ImageOptimizeResult> $items keyed by gallery item id, in processing order
     * @param int|null $lastId cursor for the next batch (after_id), null when nothing was processed
     * @param int $pending items left after the cursor
     */
    public function __construct(
        public array $items,
        public ?int  $lastId,
        public int   $pending,
    ) {
    }

    public function countByStatus(ImageOptimizeStatus $status): int
    {
        return count(array_filter($this->items, static fn (ImageOptimizeResult $r) => $r->status === $status));
    }

    public function getSavedBytes(): int
    {
        return array_sum(array_map(static fn (ImageOptimizeResult $r) => $r->getSavedBytes(), $this->items));
    }

    /**
     * @return array{items: list<array<string, mixed>>, last_id: int|null, pending: int, optimized: int, failed: int, saved_bytes: int}
     */
    public function toArray(): array
    {
        $items = [];
        foreach ($this->items as $id => $result) {
            $items[] = ['id' => $id] + $result->toArray();
        }

        return [
            'items' => $items,
            'last_id' => $this->lastId,
            'pending' => $this->pending,
            'optimized' => $this->countByStatus(ImageOptimizeStatus::Optimized),
            'failed' => $this->countByStatus(ImageOptimizeStatus::Failed),
            'saved_bytes' => $this->getSavedBytes(),
        ];
    }
}
