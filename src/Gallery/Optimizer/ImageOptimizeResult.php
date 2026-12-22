<?php

namespace Sovic\Cms\Gallery\Optimizer;

final readonly class ImageOptimizeResult
{
    /**
     * @param ImageOptimizeStatus $status
     * @param int|null $sizeBefore bytes of the source file
     * @param int|null $sizeAfter bytes of the optimized file, equals sizeBefore when the original is kept
     * @param int|null $width dimensions of the kept file (optimized or original)
     * @param int|null $height
     * @param bool $resized
     * @param string|null $message detail of Failed / skipped states
     */
    public function __construct(
        public ImageOptimizeStatus $status,
        public ?int                $sizeBefore = null,
        public ?int                $sizeAfter = null,
        public ?int                $width = null,
        public ?int                $height = null,
        public bool                $resized = false,
        public ?string             $message = null,
    ) {
    }

    public function getSavedBytes(): int
    {
        if ($this->status !== ImageOptimizeStatus::Optimized || $this->sizeBefore === null || $this->sizeAfter === null) {
            return 0;
        }

        return max(0, $this->sizeBefore - $this->sizeAfter);
    }

    /**
     * @return array{status: string, size_before: int|null, size_after: int|null, saved_bytes: int, width: int|null, height: int|null, resized: bool, message: string|null}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'size_before' => $this->sizeBefore,
            'size_after' => $this->sizeAfter,
            'saved_bytes' => $this->getSavedBytes(),
            'width' => $this->width,
            'height' => $this->height,
            'resized' => $this->resized,
            'message' => $this->message,
        ];
    }
}
