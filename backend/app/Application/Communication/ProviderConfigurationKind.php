<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Independent Group 12 CPR.R001 configuration identities. */
enum ProviderConfigurationKind: string
{
    case ProviderDefinition = 'provider_definition';
    case ProviderConnection = 'provider_connection';
    case SenderIdentity = 'sender_identity';
    case ExternalRegistration = 'external_registration';
    case Route = 'route';
}
