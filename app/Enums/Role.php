<?php

namespace App\Enums;

enum Role: string
{
    case Superadmin = 'superadmin';
    case User = 'user';
}
