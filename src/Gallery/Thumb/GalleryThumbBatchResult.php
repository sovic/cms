<?php

namespace Sovic\Cms\Gallery\Thumb;

final readonly class GalleryThumbBatchResult
{
    /**
     * @param array<int, string|null> $items gallery item id => error message (null = generated), in processing order
     * @param int|null $lastId cursor for the next batch, null when nothing was processed
     * @param int $pending items left after the cursor
     */
    public function __construct(
        public array $items,
        public ?int  $lastId,
        public int   $pending,
    ) {
    }

    public function countFailed(): int
    {
        return count(array_filter($this->items, static fn (?string $error) => $error !== null));
    }

    /**
     * @return array{items: list<array{id: int, status: string, message: string|null}>, last_id: int|null, pending: int, generated: int, failed: int}
     */
    public function toArray(): array
    {
        $items = [];
        foreach ($this->items as $id => $error) {
            $items[] = [
                'id' => $id,
                'status' => $error === null ? 'generated' : 'failed',
                'message' => $error,
            ];
        }

        return [
            'items' => $items,
            'last_id' => $this->lastId,
            'pending' => $this->pending,
            'generated' => count($this->items) - $this->countFailed(),
            'failed' => $this->countFailed(),
        ];
    }
}
