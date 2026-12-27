<?php

namespace Sovic\Cms\Controller\Admin\Api\Web;

use Doctrine\ORM\EntityManagerInterface;
use Sovic\Cms\Ai\AiEmailAssistant;
use Sovic\Cms\Ai\Dto\EmailContext;
use Sovic\Cms\Ai\Exception\AiException;
use Sovic\Cms\Controller\Admin\Api\AbstractBaseApiController;
use Sovic\Cms\Controller\Admin\Api\Trait\AiApiTrait;
use Sovic\Cms\Email\EmailManager;
use Sovic\Cms\Email\EmailSettingsInterface;
use Sovic\Cms\Entity\Email;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Sovic\Cms\User\UserEntityInterface;

/**
 * AI assistant of the email template edit form (admin:email:edit).
 */
class AiEmailController extends AbstractBaseApiController
{
    use AiApiTrait;

    private const int MaxMessageLength = 20000;

    /**
     * Raw HTML of the current body and the last draft, each.
     */
    private const int MaxContentLength = 200000;

    public function __construct(
        EntityManagerInterface                  $entityManager,
        private readonly AiEmailAssistant       $assistant,
        private readonly EmailManager           $emailManager,
        private readonly EmailSettingsInterface $emailSettings,
    ) {
        parent::__construct($entityManager);
    }

    /**
     * Prepares subject and body of an email template from the editor's request and the unsaved form values.
     * id 0 is a new, not yet saved template.
     */
    #[Route(
        '/admin/api/web/ai/email/{id}/message',
        name: 'admin:api:web:ai:email:message',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    public function message(int $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $user = $this->getUser();
        if (!$user instanceof UserEntityInterface) {
            throw $this->createAccessDeniedException();
        }

        $fail = $this->failIfAiDisabled($user);
        if ($fail !== null) {
            return $fail;
        }

        $email = null;
        if ($id > 0) {
            $email = $this->entityManager->getRepository(Email::class)->find($id);
            if ($email === null) {
                return $this->aiFail('email_not_found', 404);
            }
        }

        $data = $this->getRequestData($request);
        $message = trim((string) ($data['message'] ?? ''));
        if ($message === '') {
            return $this->aiFail('empty_message');
        }
        $name = is_string($data['name'] ?? null) ? $data['name'] : (string) $email?->getName();
        $subject = is_string($data['subject'] ?? null) ? $data['subject'] : (string) $email?->getSubject();
        $content = is_string($data['current_content'] ?? null) ? $data['current_content'] : (string) $email?->getBody();
        $lastDraft = is_string($data['last_draft'] ?? null) ? $data['last_draft'] : null;
        if (
            mb_strlen($message) > self::MaxMessageLength
            || mb_strlen($content) > self::MaxContentLength
            || mb_strlen((string) $lastDraft) > self::MaxContentLength
        ) {
            return $this->aiFail('message_too_long');
        }

        $emailId = $email?->getEmailId();
        $context = new EmailContext(
            mb_substr($name, 0, 200),
            mb_substr($subject, 0, 200),
            $email?->getLang() ?: 'cs',
            $content,
            $emailId ? $this->emailSettings->getVariablesForEmailId($emailId) : [],
            $lastDraft,
        );

        set_time_limit(180);

        try {
            $draft = $this->assistant->generate($user, $message, $context);
        } catch (AiException $e) {
            return $this->aiFailFromException($e);
        }

        $this->data['html'] = $draft->html;
        // body formatted by the email theme (CTA button, paragraph and link styles), for the preview only
        $this->data['preview_html'] = $draft->html !== null ? $this->emailManager->formatHtml($draft->html) : null;
        $this->data['reply'] = $draft->reply;
        $this->data['subject'] = $draft->subject;

        return $this->sendSuccess();
    }
}
