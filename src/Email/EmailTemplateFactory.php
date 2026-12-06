<?php

namespace Sovic\Cms\Email;

use Sovic\Cms\Entity\Email as EmailEntity;
use Sovic\Common\Model\EntityModelFactory;

final class EmailTemplateFactory extends EntityModelFactory
{
    public function loadByEntity(?EmailEntity $entity = null): ?EmailTemplate
    {
        return $this->loadEntityModel($entity, EmailTemplate::class);
    }
}
