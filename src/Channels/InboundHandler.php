<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

/**
 * The application's code for one inbound message (D60 W5). It opens or resumes the sender's session with
 * `$handoff->assertion` through module-auth, then does what the message asks. Returning marks the message
 * handled; throwing retries it later (rule channels.handler-retry), so the handler must be idempotent on
 * `$handoff->inboundId`.
 */
interface InboundHandler
{
    public function handle(InboundHandoff $handoff): void;
}
