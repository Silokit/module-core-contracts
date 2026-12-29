<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Mcp;

/** Contracts `mcp/tool.effect` (D73 MC1). */
enum ToolEffect: string
{
    case Read = 'read';
    case Write = 'write';
}
