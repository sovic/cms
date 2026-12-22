<?php

namespace Sovic\Cms\Gallery\Thumb;

use RuntimeException;

/**
 * Another thumbnail batch of the same gallery is running.
 */
final class GalleryThumbLockedException extends RuntimeException
{
}
