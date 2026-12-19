<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum MessageTemplateVariantVersionState: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Discarded = 'discarded';

    public function allowsEdit(LogicalMessageTemplateState $template): bool
    {
        return $template->allowsVariantChanges() && $this === self::Draft;
    }

    public function allowsValidation(LogicalMessageTemplateState $template): bool
    {
        return $template->allowsVariantChanges() && in_array($this, [self::Draft, self::Published], true);
    }

    public function allowsTransitionTo(self $next, LogicalMessageTemplateState $template): bool
    {
        return $template->allowsVariantChanges() && $this === self::Draft
            && in_array($next, [self::Published, self::Discarded], true);
    }

    public function allowsEffectiveSelection(LogicalMessageTemplateState $template): bool
    {
        return $template->allowsVariantChanges() && $this === self::Published;
    }

    public function allowsNewRendering(LogicalMessageTemplateState $template): bool
    {
        return $template->allowsNewRendering() && $this === self::Published;
    }
}
