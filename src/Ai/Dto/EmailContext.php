<?php

namespace Sovic\Cms\Ai\Dto;

/**
 * Unsaved state of the email template edit form, sent to the email assistant.
 */
final readonly class EmailContext
{
    /**
     * @param array<string, string> $variables available template variables, name => description
     * @param string|null $lastDraft body HTML of the previous assistant answer, when not inserted into the editor
     */
    public function __construct(
        public string  $name,
        public string  $subject,
        public string  $lang,
        public string  $content,
        public array   $variables = [],
        public ?string $lastDraft = null,
    ) {
    }
}
