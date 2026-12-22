<?php

namespace Sovic\Cms\Gallery\Optimizer;

use RuntimeException;

/**
 * Another batch of the same gallery is running.
 */
final class GalleryOptimizerLockedException extends RuntimeException
{
}
