<?php

namespace Sovic\Cms\Email;

use Sovic\Cms\Entity\Email;
use Symfony\Component\Mime\Address;

/**
 * Optional addition to EmailSettingsInterface: a fixed sender and mail transport for email templates the application
 * sends on its own (e.g. campaigns from one verified address), so the template test email matches the real send.
 */
interface TemplateSenderSettingsInterface
{
    /**
     * Sender of the template, null = the template's own "Odesílatel - email". The name of the template
     * ("Odesílatel - jméno") is kept when set, otherwise the name of the returned address is used.
     */
    public function getTemplateFromAddress(Email $email): ?Address;

    /**
     * Mailer transport (X-Transport header) for the template, null = the default transport.
     */
    public function getTemplateTransport(Email $email): ?string;
}
