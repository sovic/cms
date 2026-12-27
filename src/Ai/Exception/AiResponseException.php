<?php

namespace Sovic\Cms\Ai\Exception;

use Throwable;

class AiResponseException extends AiException
{
    public const string Refusal = 'refusal';
    public const string Truncated = 'truncated';
    public const string InvalidResponse = 'invalid_response';

    public function __construct(
        public readonly string $reason,
        string                 $message = '',
        ?Throwable             $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : $reason, 0, $previous);
    }
}
