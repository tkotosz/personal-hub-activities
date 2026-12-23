<?php

declare(strict_types=1);

namespace App\Domain;

enum PeakKind: string
{
    case Peak = 'peak';
    case Pass = 'pass';
}
