<?php

namespace Sovic\Cms\Ai\Dto;

final readonly class EmailDraft
{
    /**
     * @param string|null $subject suggested subject, null when it should not change
     * @param string|null $html sanitized body HTML, null when the body should not change
     */
    public function __construct(
        public string  $reply,
        public ?string $subject,
        public ?string $html,
    ) {
    }
}
