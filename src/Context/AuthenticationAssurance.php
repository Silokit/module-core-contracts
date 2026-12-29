<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

enum AuthenticationAssurance: string
{
    case None = 'none';
    case SingleFactor = 'single_factor';
    case MultiFactor = 'multi_factor';
    case PhishingResistant = 'phishing_resistant';
    /** D73 AG6: an agent acting for a person under a delegation. No step-up raises it. */
    case Delegated = 'delegated';
    case ServiceCredential = 'service_credential';
    case ProviderSignature = 'provider_signature';
}
