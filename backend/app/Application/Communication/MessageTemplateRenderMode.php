<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum MessageTemplateRenderMode: string
{
    case Live = 'live';
    case SamplePreview = 'sample_preview';
}
