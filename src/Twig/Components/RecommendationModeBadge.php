<?php

namespace App\Twig\Components;

use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
class RecommendationModeBadge
{
    use DefaultActionTrait;

    #[LiveProp]
    public string $mode = 'V1';

    #[LiveProp(writable: true)]
    public bool $showHelp = false;

    #[LiveAction]
    public function toggleHelp(): void
    {
        $this->showHelp = !$this->showHelp;
    }
}
