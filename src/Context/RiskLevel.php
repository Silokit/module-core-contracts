<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

enum RiskLevel: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';
    case Unknown = 'unknown';
}
