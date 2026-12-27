<?php

namespace Sovic\Cms\User;

/**
 * The "remember me" checkbox of the sign-in form, sovic_cms.user.remember_me, see docs/user.md.
 */
enum RememberMe: string
{
    // no checkbox: the firewall decides (always_remember_me: true, or no remember-me at all)
    case Hidden = 'hidden';
    // checkbox shown, off by default (shared computers, admin-only apps)
    case Unchecked = 'unchecked';
    // checkbox shown, on by default
    case Checked = 'checked';
}
