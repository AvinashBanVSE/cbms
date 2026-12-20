<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Fixed first-party Zoho CPaaS API host mapping; arbitrary endpoints are rejected. */
enum ZohoCpaasDataCenter: string
{
    case Us = 'us';
    case India = 'in';
    case Europe = 'eu';
    case Australia = 'au';
    case Japan = 'jp';
    case China = 'cn';

    public function emailApiBaseUrl(): string
    {
        return 'https://api.zeptomail.'.$this->domainSuffix();
    }

    private function domainSuffix(): string
    {
        return match ($this) {
            self::Us => 'com',
            self::India => 'in',
            self::Europe => 'eu',
            self::Australia => 'com.au',
            self::Japan => 'jp',
            self::China => 'com.cn',
        };
    }
}
