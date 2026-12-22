<?php

namespace Sovic\Cms\Email;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Sovic\Cms\Email\Model\EmailModelInterface;
use Sovic\Cms\Entity\Email;
use Sovic\Cms\Entity\EmailLog;
use Sovic\Cms\Entity\Gallery as GalleryEntity;
use Sovic\Cms\Entity\GalleryItem;
use Sovic\Cms\Repository\GalleryItemRepository;
use Sovic\Common\Project\Settings;
use Sovic\Common\Validator\EmailValidator;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\Attribute\Required;

class EmailManager implements EmailManagerInterface
{
    protected EmailThemeInterface $emailTheme;
    protected string $basePublicUrl = '';
    protected ?RequestContext $requestContext = null;
    protected ?EmailHtmlSanitizer $htmlSanitizer = null;
    protected EntityManagerInterface $em;
    protected ?FilesystemOperator $galleryStorage = null;
    protected MailerInterface $mailer;
    protected Settings $settings;
    protected ?EmailSettingsInterface $emailSettings = null;

    #[Required]
    public function setEntityManager(EntityManagerInterface $em): void
    {
        $this->em = $em;
    }

    /**
     * Optional, provided by the application; a TemplateSenderSettingsInterface implementation sets the sender and
     * transport of template test emails.
     */
    #[Required]
    public function setEmailSettings(?EmailSettingsInterface $emailSettings = null): void
    {
        $this->emailSettings = $emailSettings;
    }

    #[Required]
    public function setMailer(MailerInterface $mailer): void
    {
        $this->mailer = $mailer;
    }

    #[Required]
    public function setTheme(EmailThemeInterface $theme): void
    {
        $this->emailTheme = $theme;
    }

    /**
     * Origin for root-relative image URLs in the body (gallery images), falls back to the router request context.
     */
    #[Required]
    public function setBasePublicUrl(
        #[Autowire('%base_public_url%')] string $basePublicUrl = '',
        ?RequestContext                         $requestContext = null,
    ): void {
        // root-relative URLs need the origin only (scheme, host, port)
        $parts = parse_url($basePublicUrl);
        $this->basePublicUrl = isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
            : '';
        $this->requestContext = $requestContext;
    }

    protected function getBasePublicUrl(): string
    {
        $context = $this->requestContext;
        if ($this->basePublicUrl !== '' || $context === null || $context->getHost() === '') {
            return $this->basePublicUrl;
        }

        $scheme = $context->getScheme();
        $port = match (true) {
            $scheme === 'http' && $context->getHttpPort() !== 80 => ':' . $context->getHttpPort(),
            $scheme === 'https' && $context->getHttpsPort() !== 443 => ':' . $context->getHttpsPort(),
            default => '',
        };

        return $scheme . '://' . $context->getHost() . $port;
    }

    #[Required]
    public function setHtmlSanitizer(EmailHtmlSanitizer $htmlSanitizer): void
    {
        $this->htmlSanitizer = $htmlSanitizer;
    }

    /**
     * Storage of gallery files, needed to send email template attachments.
     */
    #[Required]
    public function setGalleryStorage(?FilesystemOperator $galleryStorage = null): void
    {
        $this->galleryStorage = $galleryStorage;
    }

    #[Required]
    public function setSettings(Settings $settings): void
    {
        $this->settings = $settings;
    }

    public function send(
        EmailModelInterface $model,
        string              $emailTo,
        ?string             $sender = null,
        ?string             $replyTo = null,
        ?string             $template = null,
        ?bool               $log = false,
        ?string             $transportId = null,
    ): bool {
        if (EmailValidator::validate($emailTo) !== true) {
            throw new InvalidArgumentException('Invalid email address: ' . $emailTo);
        }

        $data = $model->getData();
        $email = $this->em
            ->getRepository(Email::class)
            ->findOneBy(['emailId' => $model->getId()->getId()]);

        if (!$email) {
            throw new InvalidArgumentException('Email not found for ID: ' . $model->getId()->getId());
        }

        $message = $this->buildMessage($email, $data, $emailTo, $sender, $replyTo);
        $error = $this->attachFiles($message, $email);
        if (null === $error) {
            $error = $this->sendMessage($message, $transportId);
        }

        if ($log) {
            $this->log($model->getId(), $message, $error);
        }

        return null === $error;
    }

    public function sendMessage(\Symfony\Component\Mime\Email $message, ?string $transportId = null): ?string
    {
        $error = null;
        try {
            if ($transportId) {
                $message->getHeaders()->addTextHeader('X-Transport', $transportId);
            }
            $this->mailer->send($message);
        } catch (TransportExceptionInterface $e) {
            $error = 'Transport error [' . $e->getCode() . ']: ' . $e->getMessage();
        }

        return $error;
    }

    public function formatHtml(string $html): string
    {
        return $this->emailTheme->getFormattedHtml($html);
    }

    /**
     * Email body formatted by the theme, variables are kept as {placeholders}.
     */
    public function getPreviewHtml(Email $email): string
    {
        return $this->formatHtml($this->getSanitizedBody($email));
    }

    protected function getSanitizedBody(Email $email): string
    {
        $body = ($this->htmlSanitizer ?? new EmailHtmlSanitizer())->sanitize($email->getBody());

        return $this->absolutizeImageUrls($body);
    }

    /**
     * Email clients cannot load root-relative URLs (/gallery/...), prefix them with the public base URL
     * (base_public_url origin, or the current request / router default_uri).
     */
    public function absolutizeImageUrls(string $html): string
    {
        $baseUrl = $this->getBasePublicUrl();
        if ($baseUrl === '') {
            return $html;
        }

        // sanitized HTML, attributes are always double-quoted
        return preg_replace_callback(
            '/(<img\b[^>]*\ssrc=")(\/(?!\/)[^"]*)"/i',
            static fn(array $matches): string => $matches[1] . $baseUrl . $matches[2] . '"',
            $html,
        ) ?? $html;
    }

    public function sendTest(Email $email, string $emailTo): bool
    {
        $message = $this->buildMessage($email, [], $emailTo);
        $message->subject('(TEST) ' . $email->getSubject());

        // same sender and transport as the real send of the template, when the application fixes them
        $transportId = null;
        if ($this->emailSettings instanceof TemplateSenderSettingsInterface) {
            $from = $this->emailSettings->getTemplateFromAddress($email);
            if ($from !== null) {
                $message->from(new Address($from->getAddress(), $email->getFromName() ?: $from->getName()));
            }
            $transportId = $this->emailSettings->getTemplateTransport($email);
        }

        $error = $this->attachFiles($message, $email);
        if (null === $error) {
            $error = $this->sendMessage($message, $transportId);
        }

        return null === $error;
    }

    /**
     * Attaches all files of the email template attachments gallery (EmailTemplate), in gallery order.
     * The email is not sent without its attachments, returns an error instead.
     */
    protected function attachFiles(\Symfony\Component\Mime\Email $message, Email $email): ?string
    {
        return $this->attachItems($message, $this->getAttachmentItems($email));
    }

    /**
     * Attaches the files of gallery items to the message, in the given order.
     * Returns an error when a file is missing or cannot be read, the message must not be sent without it.
     *
     * @param GalleryItem[] $items
     */
    public function attachItems(\Symfony\Component\Mime\Email $message, array $items): ?string
    {
        if (empty($items)) {
            return null;
        }
        if (null === $this->galleryStorage) {
            return 'Attachment error: gallery storage is not configured';
        }

        $mimeTypes = MimeTypes::getDefault();
        foreach ($items as $item) {
            $path = $item->getPath();
            if (empty($path)) {
                return 'Attachment error: gallery item ' . $item->getId() . ' has no file';
            }

            try {
                // read as string, a stream could not be serialized for async (messenger) sending
                $body = $this->galleryStorage->read($path);
            } catch (FilesystemException $e) {
                return 'Attachment error [' . $item->getId() . ']: ' . $e->getMessage();
            }

            $extension = (string) $item->getExtension();
            $filename = ($item->getName() ?: (string) $item->getId()) . ($extension !== '' ? '.' . $extension : '');
            $contentType = $extension !== '' ? ($mimeTypes->getMimeTypes($extension)[0] ?? null) : null;

            $message->attach($body, $filename, $contentType);
        }

        return null;
    }

    /**
     * Files of the email template attachments gallery (EmailTemplate).
     *
     * @return GalleryItem[] in gallery order, without unfinished uploads
     */
    public function getAttachmentItems(Email $email): array
    {
        return $this->getGalleryItems(
            EmailTemplate::GalleryModelName,
            $email->getId(),
            EmailTemplate::AttachmentsGalleryName,
        );
    }

    /**
     * Files of any gallery, to be attached with attachItems() (e.g. documents of an application model).
     *
     * @return GalleryItem[] in gallery order, without unfinished uploads
     */
    public function getGalleryItems(string $model, int $modelId, string $galleryName): array
    {
        $gallery = $this->em->getRepository(GalleryEntity::class)->findOneBy([
            'model' => $model,
            'modelId' => $modelId,
            'name' => $galleryName,
        ]);
        if (null === $gallery) {
            return [];
        }

        /** @var GalleryItemRepository $repo */
        $repo = $this->em->getRepository(GalleryItem::class);

        // the query left-joins items, an empty gallery returns a null row
        return array_values(array_filter(
            $repo->findByGallery($gallery),
            static fn(?GalleryItem $item) => $item instanceof GalleryItem && !$item->isTemp(),
        ));
    }

    public function log(EmailIdInterface $emailId, \Symfony\Component\Mime\Email $message, ?string $error = null): void
    {
        $log = new EmailLog();
        $log->setEmailTo($message->getTo()[0]->getAddress());
        $log->setEmailName($emailId->getLabel());
        $log->setEmailId($emailId->getId());
        $log->setSubject($message->getSubject());
        $log->setError($error);

        $this->em->persist($log);
        $this->em->flush();
    }

    private function buildMessage(
        Email   $email,
        array   $data,
        string  $emailTo,
        ?string $sender = null,
        ?string $replyTo = null,
    ): TemplatedEmail {
        $theme = $this->emailTheme;
        // sanitize the template only, variables are inserted by code
        $body = $this->getSanitizedBody($email);
        $subject = $email->getSubject();
        foreach ($data as $key => $value) {
            $body = str_replace('{' . $key . '}', $value, $body);
            $subject = str_replace('{' . $key . '}', $value, $subject);
        }
        $data['body'] = $this->formatHtml($body);
        $data['subject'] = $subject;
        $data['theme'] = $theme->getTheme();
        $data['recipient_email'] = $emailTo;

        $emailSignature = $this->settings->get('mailer', 'email_signature');
        if (!empty($emailSignature)) {
            $data['email_signature'] = $theme->getFormattedFooterHtml($emailSignature);
        }

        $senderAddress = null;
        if ($sender && EmailValidator::validate($sender) === true) {
            $senderAddress = new Address($sender);
        }

        $fromEmail = $email->getFromEmail() ?? $emailTo;
        $fromAddress = new Address($fromEmail, $email->getFromName() ?? '');
        $message = new TemplatedEmail();
        $message->text(html_entity_decode(strip_tags($body)));
        $message->htmlTemplate('@CmsBundle/email/default.html.twig');
        $message->context($data);
        $message->from($fromAddress);
        if ($senderAddress) {
            $message->sender($senderAddress);
        }
        $message->to($emailTo);
        if ($replyTo && EmailValidator::validate($replyTo) === true) {
            $message->replyTo($replyTo);
        }
        $message->subject($subject);
        $message->html($body);

        return $message;
    }
}
