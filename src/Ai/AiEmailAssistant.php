<?php

namespace Sovic\Cms\Ai;

use Sovic\Cms\Ai\Dto\EmailContext;
use Sovic\Cms\Ai\Dto\EmailDraft;
use Sovic\Cms\Ai\Exception\AiResponseException;
use Sovic\Cms\Email\EmailHtmlSanitizer;
use Sovic\Cms\User\UserEntityInterface;

/**
 * Prepares e-mail template texts and body HTML following basic e-mail guidelines.
 * Stateless: the client sends the unsaved form state and its last draft with every request, no conversation is stored.
 */
readonly class AiEmailAssistant
{
    private const string Effort = 'low';
    private const int MaxTokens = 8000;

    public function __construct(
        private AiJsonCompletion   $completion,
        private EmailPromptBuilder $promptBuilder,
        private EmailHtmlSanitizer $sanitizer,
    ) {
    }

    public function generate(UserEntityInterface $user, string $message, EmailContext $context): EmailDraft
    {
        $data = $this->completion->complete(
            $user,
            $this->promptBuilder->buildSystemPrompt(),
            $this->promptBuilder->buildPrompt($message, $context),
            $this->promptBuilder->outputSchema(),
            self::Effort,
            self::MaxTokens,
        );

        if (!isset($data['reply']) || !is_string($data['reply'])) {
            throw new AiResponseException(AiResponseException::InvalidResponse, 'Response is missing "reply".');
        }

        $html = is_string($data['html'] ?? null) ? trim($data['html']) : '';
        if ($html !== '') {
            $html = trim($this->sanitizer->sanitize($html));
        }

        // subject is a single line
        $subject = is_string($data['subject'] ?? null) ? trim(preg_replace('/\s+/u', ' ', $data['subject'])) : '';
        $subject = mb_substr($subject, 0, EmailPromptBuilder::SubjectMaxLength);

        return new EmailDraft(
            trim($data['reply']),
            $subject !== '' ? $subject : null,
            $html !== '' ? $html : null,
        );
    }
}
