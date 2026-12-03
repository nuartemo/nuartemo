<?php

namespace App\Enums;

enum MovementKind: string
{
    case Withdrawal = 'withdrawal';
    case Return = 'return';
}
