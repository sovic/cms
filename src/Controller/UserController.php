<?php

namespace Sovic\Cms\Controller;

use Sovic\Cms\Controller\Trait\UserControllerTrait;
use Sovic\Cms\Controller\Trait\UserSettingsControllerTrait;
use Sovic\Common\Controller\Trait\BaseControllerTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Public user pages (sign up / in, forgot password, dashboard, settings), see docs/user.md.
 * Apps usually build their own controller with the traits instead.
 */
class UserController extends AbstractController
{
    use BaseControllerTrait;
    use UserControllerTrait;
    use UserSettingsControllerTrait;
}
