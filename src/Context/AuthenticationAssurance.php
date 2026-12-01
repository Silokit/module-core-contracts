<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

enum AuthenticationAssurance: string
{
    case None = 'none';
    case SingleFactor = 'single_factor';
    case MultiFactor = 'multi_factor';
    case PhishingResistant = 'phishing_resistant';
    case ServiceCredential = 'service_credential';
    case ProviderSignature = 'provider_signature';
}
