<?php

namespace App\Enums;

enum UserRole: string
{
    case Individual = 'individual';
    case Corporate = 'corporate';
    case Admin = 'admin';
    case Superuser = 'superuser';

    public const MEMBERS = [self::Individual, self::Corporate];

    public function isMember(): bool
    {
        return in_array($this, self::MEMBERS, true);
    }
}
